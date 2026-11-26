<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\Po;
use App\Models\PoItem;
use App\Models\PoItemBatch;
use App\Models\SuratJalan;
use App\Models\Transaction;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PoController extends Controller
{
    // GET /po           -> semua PO (buat Rekap PO)
    // GET /po?status=open,partial -> hanya PO yang belum closed (buat dropdown di form Keluar)
    public function index(Request $request)
    {
        $query = Po::with('items.batches', 'approvalMkt1User', 'approvalPcdUser', 'approvalMkt2User')->orderBy('po_date', 'desc');

        if ($request->status) {
            $statuses = explode(',', $request->status);
            $query->whereIn('status', $statuses);
        }

        $pos = $query->get();

        // Total replacement per item PO (kiriman ulang part NG; tidak dihitung ke qty terkirim)
        $replacementByItem = Transaction::whereIn('po_item_id', $pos->flatMap(fn ($p) => $p->items->pluck('id')))
            ->where('type', 'keluar')->where('kategori_keluar', 'replacement')
            ->selectRaw('po_item_id, SUM(qty) as total')->groupBy('po_item_id')
            ->pluck('total', 'po_item_id');

        $labelByItem = $this->labelStatsByItem($pos->flatMap(fn ($p) => $p->items->pluck('id')));

        return response()->json($pos->map(function ($po) use ($replacementByItem, $labelByItem) {
            return $this->labelPayload($po, $labelByItem) + [
                'replacement_total' => (int) $po->items->sum(fn ($it) => (int) ($replacementByItem[$it->id] ?? 0)),
                'id'              => $po->id,
                'po_number'       => $po->po_number,
                'po_date'         => $po->po_date,
                'customer_id'     => $po->customer_id,
                'target_delivery' => $po->target_delivery,
                'project'         => $po->project,
                'status'          => $po->status,
                'item_count'      => $po->items->count(),
                'items'           => $po->items->map(fn ($it) => [
                    'id'            => $it->id,
                    'part_number'   => $it->part->part_number ?? '',
                    'part_name'     => $it->part->part_name ?? '',
                    'qty_order'     => $it->qty_order,
                    'qty_delivered' => $it->qty_delivered,
                    'replacement_qty' => (int) ($replacementByItem[$it->id] ?? 0),
                    'status'        => $it->status,
                    'batches'       => $it->batches->map(fn ($b) => [
                        'id'            => $b->id,
                        'batch_number'  => $b->batch_number,
                        'qty'           => $b->qty,
                        'qty_delivered' => $b->qty_delivered,
                        'target_date'   => $b->target_date,
                        'status'        => $b->status,
                    ]),
                ]),
            ] + $this->approvalPayload($po);
        }));
    }

    // GET /po/{id} -> detail 1 PO
    public function show($id)
    {
        $po = Po::with('items.part', 'items.batches', 'approvalMkt1User', 'approvalPcdUser', 'approvalMkt2User')->findOrFail($id);

        // Status Surat Jalan per item: transaksi Keluar yang ID-nya sudah tercatat di Surat Jalan manapun
        // dianggap "sudah SJ", sisanya "sudah keluar tapi belum SJ".
        $usedSjIds = SuratJalan::pluck('transaction_ids')->filter()->flatten()->map(fn ($v) => (int) $v)->all();
        $keluarByItem = Transaction::whereIn('po_item_id', $po->items->pluck('id'))
            ->where('type', 'keluar')
            ->where(fn ($q) => $q->whereNull('kategori_keluar')->orWhere('kategori_keluar', '!=', 'replacement'))
            ->get(['id', 'po_item_id', 'qty'])
            ->groupBy('po_item_id');

        // Riwayat replacement (kiriman ulang part NG) -> tampil terpisah, tidak masuk hitungan terkirim
        $replacementRows = Transaction::with('part', 'user')
            ->whereIn('po_item_id', $po->items->pluck('id'))
            ->where('type', 'keluar')->where('kategori_keluar', 'replacement')
            ->orderBy('date')->orderBy('id')->get();
        $sjByTransaction = [];
        foreach (SuratJalan::all(['id', 'no_surat_jalan', 'transaction_ids']) as $sj) {
            foreach (($sj->transaction_ids ?? []) as $tid) {
                $sjByTransaction[(int) $tid] = $sj->no_surat_jalan ?: ('#' . $sj->id);
            }
        }
        $replacementByItem = $replacementRows->groupBy('po_item_id');
        $labelByItem = $this->labelStatsByItem($po->items->pluck('id'));

        return response()->json($this->labelPayload($po, $labelByItem) + [
            'id'              => $po->id,
            'po_number'       => $po->po_number,
            'po_date'         => $po->po_date,
            'customer_id'     => $po->customer_id,
            'target_delivery' => $po->target_delivery,
            'project'         => $po->project,
            'status'          => $po->status,
            'replacements'    => $replacementRows->map(fn ($t) => [
                'id'          => $t->id,
                'date'        => $t->date,
                'part_number' => $t->part->part_number ?? '',
                'part_name'   => $t->part->part_name ?? '',
                'qty'         => $t->qty,
                'keterangan'  => $t->keterangan,
                'no_sj'       => $sjByTransaction[(int) $t->id] ?? null,
                'input_by'    => $t->user->name ?? '-',
            ])->values(),
            'items'           => $po->items->map(fn ($it) => [
                'id'            => $it->id,
                'part_number'   => $it->part->part_number ?? '',
                'part_name'     => $it->part->part_name ?? '',
                'qty_order'     => $it->qty_order,
                'qty_delivered' => $it->qty_delivered,
                'stok'          => (int) ($it->part->stock ?? 0), // stok saat ini dari Daftar Part (After QC)
                'plant'         => $it->part->plant ?? null,      // customer tujuan dari Daftar Part
                'replacement_qty' => (int) $replacementByItem->get($it->id, collect())->sum('qty'),
                'status'        => $it->status,
                'sj_qty'        => (int) $keluarByItem->get($it->id, collect())->filter(fn ($t) => in_array((int) $t->id, $usedSjIds, true))->sum('qty'),
                'belum_sj_qty'  => (int) $keluarByItem->get($it->id, collect())->reject(fn ($t) => in_array((int) $t->id, $usedSjIds, true))->sum('qty'),
                // Qty order item ini yang sudah / belum dibuatkan label
                'label_qty'       => $this->labelDone($labelByItem, $it),
                'belum_label_qty' => max(0, (int) $it->qty_order - $this->labelDone($labelByItem, $it)),
                'batches'       => $it->batches->map(fn ($b) => [
                    'id'            => $b->id,
                    'batch_number'  => $b->batch_number,
                    'qty'           => $b->qty,
                    'qty_delivered' => $b->qty_delivered,
                    'target_date'   => $b->target_date,
                    'status'        => $b->status,
                ]),
            ]),
        ] + $this->approvalPayload($po));
    }

    // POST /po/{id}/bulk-out -> Out beberapa part sekaligus dari Detail PO (khusus yang Ready delivery).
    // Isinya sama dengan Input Keluar kategori PO (stok turun, progress PO naik), tapi semua-atau-tidak-sama-sekali.
    public function bulkOut($id, Request $request)
    {
        $request->validate([
            'date'               => 'required|date',
            'tujuan'             => 'nullable|string|max:100',
            'items'              => 'required|array|min:1|max:100',
            'items.*.po_item_id' => 'required|integer|distinct',
            'items.*.qty'        => 'required|integer|min:1',
            'items.*.keterangan' => 'nullable|string|max:255',
            'items.*.tujuan'     => 'nullable|string|max:100',
        ]);

        $po = Po::findOrFail($id);
        if ($po->approvalStage() !== 'delivery') {
            return response()->json(['message' => 'PO ini belum masuk tahap delivery, barang belum bisa di-out dari sini.'], 422);
        }

        $created = [];
        $lines   = [];

        try {
            DB::transaction(function () use ($request, $po, &$created, &$lines) {
                foreach ($request->items as $row) {
                    $item = $po->items()->lockForUpdate()->find($row['po_item_id']);
                    if (!$item) {
                        throw new \RuntimeException('Ada part yang bukan bagian dari PO ini.');
                    }

                    $part = Part::lockForUpdate()->find($item->part_id);
                    $pn   = $part->part_number ?? ('#' . $item->id);
                    $qty  = (int) $row['qty'];
                    $sisa = (int) $item->qty_order - (int) $item->qty_delivered;

                    if ($qty > $sisa) {
                        throw new \RuntimeException("{$pn}: qty melebihi sisa PO (sisa {$sisa}).");
                    }
                    if (!$part || $part->stock < $qty) {
                        throw new \RuntimeException("{$pn}: stok tidak cukup (stok " . ($part->stock ?? 0) . ", diminta {$qty}).");
                    }

                    $part->decrement('stock', $qty);

                    $trx = Transaction::create([
                        'part_id'         => $part->id,
                        'type'            => 'keluar',
                        'qty'             => $qty,
                        'date'            => $request->date,
                        'time'            => now()->format('H:i:s'),
                        'status_qc'       => 'After Check QC',
                        'keterangan'      => ($row['keterangan'] ?? null) ?: null, // tampil di History
                        'tujuan'          => ($row['tujuan'] ?? null) ?: $request->tujuan, // per part, kalau kosong pakai tujuan umum
                        'kategori_keluar' => 'po',
                        'po_item_id'      => $item->id,
                        'user_id'         => $request->user()->id,
                    ]);
                    $item->addDelivery($qty);

                    $created[] = $trx->id;
                    $lines[]   = "{$pn} x{$qty}";
                }
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage() . ' Tidak ada barang yang di-out.'], 422);
        }

        ActivityLogger::log(
            $request, 'create', 'Po', $po->id,
            "Out dari Detail PO {$po->po_number}: " . count($created) . ' part (' . implode(', ', $lines) . ')'
        );

        return response()->json(['message' => count($created) . ' part berhasil di-out.', 'ids' => $created], 201);
    }

    // Status label per PO: dihitung dari QTY ORDER vs qty yang sudah dibuatkan label (po_items.label_qty).
    // Kolom label_qty dicek dulu supaya Rekap PO tetap jalan kalau migration-nya belum dijalankan.
    private function labelStatsByItem($itemIds)
    {
        if (!Schema::hasColumn('po_items', 'label_qty')) {
            return collect();
        }

        return DB::table('po_items')->whereIn('id', $itemIds)->get(['id', 'qty_order', 'label_qty'])->keyBy('id');
    }

    private function labelDone($labelByItem, $it): int
    {
        $row = $labelByItem[$it->id] ?? null;

        return $row ? min((int) $row->label_qty, (int) $row->qty_order) : 0;
    }

    private function labelPayload(Po $po, $labelByItem): array
    {
        $total = (int) $po->items->sum(fn ($it) => (int) $it->qty_order);
        $done  = (int) $po->items->sum(fn ($it) => $this->labelDone($labelByItem, $it));

        return [
            'label_total'  => $total,  // total qty order PO ini (pcs)
            'label_done'   => $done,   // qty yang sudah dibuatkan label (pcs)
            'label_status' => $total === 0 ? 'none' : ($done === 0 ? 'belum' : ($done >= $total ? 'sudah' : 'sebagian')),
        ];
    }

    // Susunan data approval yang dipakai bareng di index() & show()
    private function approvalPayload(Po $po): array
    {
        return [
            'approval_stage'    => $po->approvalStage(),
            'approval_mkt1_by'  => $po->approvalMkt1User->name ?? null,
            'approval_mkt1_at'  => $po->approval_mkt1_at,
            'approval_pcd_by'   => $po->approvalPcdUser->name ?? null,
            'approval_pcd_at'   => $po->approval_pcd_at,
            'approval_mkt2_by'  => $po->approvalMkt2User->name ?? null,
            'approval_mkt2_at'  => $po->approval_mkt2_at,
        ];
    }

    // POST /po/{id}/approve -> approve tahap saat ini (mkt1 -> pcd -> mkt2), sesuai role user yang login
    public function approve($id, Request $request)
    {
        $po = Po::findOrFail($id);
        $role = $request->user()->role ?? 'user';
        $stage = $po->approvalStage();

        if ($stage === 'delivery') {
            return response()->json(['message' => 'PO ini belum Closed (delivery belum selesai), belum bisa diapprove.'], 422);
        }
        if ($stage === 'completed') {
            return response()->json(['message' => 'PO ini sudah selesai semua tahap approval-nya.'], 422);
        }

        $stepRoles = ['mkt1' => 'marketing', 'pcd' => 'pcd', 'mkt2' => 'marketing'];
        if (!in_array($role, [$stepRoles[$stage], 'admin'])) {
            return response()->json(['message' => 'Tidak diizinkan approve tahap ini.'], 403);
        }

        $po->{"approval_{$stage}_by"} = $request->user()->id;
        $po->{"approval_{$stage}_at"} = now();
        $po->save();

        $newStage = $po->approvalStage();
        $message = $newStage === 'completed' ? 'PO selesai! Semua tahap approval sudah lengkap.' : 'Approval berhasil, lanjut ke tahap berikutnya.';

        ActivityLogger::log($request, 'approve', 'Po', $po->id, "Approve tahap {$stage} untuk PO {$po->po_number}");

        return response()->json(['message' => $message, 'approval_stage' => $newStage]);
    }

    // POST /po -> bikin PO baru + items sekaligus (role dicek di middleware route)
    public function store(Request $request)
    {
        $request->validate([
            'po_number'                    => 'required|string|unique:po,po_number',
            'po_date'                      => 'required|date',
            'customer_id'                  => 'nullable|string',
            'target_delivery'              => 'nullable|date',
            'project'                      => 'nullable|string',
            'items'                        => 'required|array|min:1',
            'items.*.part_number'          => 'required|string',
            'items.*.qty_order'            => 'required|integer|min:1',
            'items.*.batches'              => 'nullable|array|min:1',
            'items.*.batches.*.qty'        => 'required_with:items.*.batches|integer|min:1',
            'items.*.batches.*.target_date'=> 'nullable|date',
        ]);

        $po = DB::transaction(function () use ($request) {
            $po = Po::create([
                'po_number'       => $request->po_number,
                'po_date'         => $request->po_date,
                'customer_id'     => $request->customer_id,
                'target_delivery' => $request->target_delivery,
                'project'         => $request->project,
                'created_by'      => $request->user()->id ?? null,
                'status'          => 'open',
            ]);

            foreach ($request->items as $item) {
                $part = Part::where('part_number', $item['part_number'])->firstOrFail();
                $poItem = PoItem::create([
                    'po_id'     => $po->id,
                    'part_id'   => $part->id,
                    'qty_order' => $item['qty_order'],
                ]);

                // Kalau breakdown batch dikirim, pakai itu. Kalau tidak, 1 batch nampung semua qty (backward compatible).
                $batches = $item['batches'] ?? [['qty' => $item['qty_order'], 'target_date' => null]];
                foreach ($batches as $i => $batch) {
                    PoItemBatch::create([
                        'po_item_id'   => $poItem->id,
                        'batch_number' => $i + 1,
                        'qty'          => $batch['qty'],
                        'target_date'  => $batch['target_date'] ?? null,
                    ]);
                }
            }

            return $po;
        });

        ActivityLogger::log($request, 'create', 'Po', $po->id, "Membuat PO baru {$po->po_number} (" . count($request->items) . " item)");

        return response()->json(['message' => 'PO berhasil disimpan', 'id' => $po->id], 201);
    }

    // POST /po/{id}/items -> tambah 1 part baru ke PO yang udah ada
    // Cuma boleh selama PO belum closed (approval belum mulai sama sekali)
    // POST /po/{id}/items -> tambah 1 part baru ke PO yang udah ada
    // Boleh kapan aja (Open/Partial/Closed). Kalau PO-nya udah Closed & mungkin udah keburu
    // ada approval yang jalan, nambah part di sini otomatis buka lagi status delivery-nya
    // dan me-reset approval dari awal (mulai lagi dari tahap Marketing).
    public function addItem($id, Request $request)
    {
        $po = Po::findOrFail($id);

        $request->validate([
            'part_number' => 'required|string',
            'qty_order'   => 'required|integer|min:1',
        ]);

        $part = Part::where('part_number', $request->part_number)->firstOrFail();

        $exists = $po->items()->where('part_id', $part->id)->exists();
        if ($exists) {
            return response()->json(['message' => 'Part ini sudah ada di PO ini.'], 422);
        }

        $wasClosed = $po->status === 'closed';

        $item = PoItem::create([
            'po_id'     => $po->id,
            'part_id'   => $part->id,
            'qty_order' => $request->qty_order,
            'status'    => 'open',
        ]);

        PoItemBatch::create([
            'po_item_id'   => $item->id,
            'batch_number' => 1,
            'qty'          => $request->qty_order,
        ]);

        if ($wasClosed) {
            $po->approval_mkt1_by = null;
            $po->approval_mkt1_at = null;
            $po->approval_pcd_by  = null;
            $po->approval_pcd_at  = null;
            $po->approval_mkt2_by = null;
            $po->approval_mkt2_at = null;
            $po->save();
        }

        $po->refreshStatus();

        $label = $wasClosed
            ? "Tambah part {$part->part_number} (qty {$request->qty_order}) ke PO {$po->po_number} yang sudah Closed — approval direset dari awal."
            : "Tambah part {$part->part_number} (qty {$request->qty_order}) ke PO {$po->po_number}";
        ActivityLogger::log($request, 'update', 'Po', $po->id, $label);

        $message = $wasClosed
            ? 'Part berhasil ditambahkan. PO ini sebelumnya Closed, approval sudah direset dari awal.'
            : 'Part berhasil ditambahkan';

        return response()->json(['message' => $message, 'id' => $item->id], 201);
    }

    // PUT /po/{id}/items/{itemId}/add-qty -> tambah qty_order ke part yang udah ada di PO
    // Boleh kapan aja (Open/Partial/Closed). Qty baru ini "ditempelin" diam-diam ke batch
    // terakhir (gak muncul jadi Batch baru), biar total qty_order tetap sinkron sama batch.
    // Sama kayak addItem(): kalau PO-nya udah Closed, approval direset dari awal.
    public function addQty($id, $itemId, Request $request)
    {
        $po = Po::findOrFail($id);
        $item = $po->items()->findOrFail($itemId);

        $request->validate([
            'qty'            => 'required|integer|min:1',
            'as_new_batch'   => 'nullable|boolean',
            'target_date'    => 'nullable|date',
        ]);

        $wasClosed = $po->status === 'closed';

        $item->qty_order += $request->qty;

        if ($request->boolean('as_new_batch')) {
            // Jadiin batch baru yang keliatan terpisah (Batch 2, Batch 3, dst), boleh dikasih target tanggal.
            $nextBatchNumber = ($item->batches()->max('batch_number') ?? 0) + 1;
            PoItemBatch::create([
                'po_item_id'   => $item->id,
                'batch_number' => $nextBatchNumber,
                'qty'          => $request->qty,
                'target_date'  => $request->target_date,
            ]);
        } else {
            // Default: nambah diam-diam ke batch terakhir, gak muncul jadi batch baru.
            $lastBatch = $item->batches()->orderBy('batch_number', 'desc')->first();
            if ($lastBatch) {
                $lastBatch->qty += $request->qty;
                $lastBatch->save();
            } else {
                PoItemBatch::create(['po_item_id' => $item->id, 'batch_number' => 1, 'qty' => $item->qty_order]);
            }
        }

        $item->status = $item->qty_delivered >= $item->qty_order
            ? 'closed'
            : ($item->qty_delivered > 0 ? 'partial' : 'open');
        $item->save();

        if ($wasClosed) {
            $po->approval_mkt1_by = null;
            $po->approval_mkt1_at = null;
            $po->approval_pcd_by  = null;
            $po->approval_pcd_at  = null;
            $po->approval_mkt2_by = null;
            $po->approval_mkt2_at = null;
            $po->save();
        }

        $po->refreshStatus();

        $partNumber = $item->part->part_number ?? ('#' . $item->id);
        $label = $wasClosed
            ? "Tambah qty {$request->qty} pada part {$partNumber} di PO {$po->po_number} yang sudah Closed — approval direset dari awal."
            : "Tambah qty {$request->qty} pada part {$partNumber} di PO {$po->po_number}";
        ActivityLogger::log($request, 'update', 'Po', $po->id, $label);

        $message = $wasClosed
            ? 'Qty berhasil ditambahkan. PO ini sebelumnya Closed, approval sudah direset dari awal.'
            : 'Qty berhasil ditambahkan';

        return response()->json(['message' => $message, 'qty_order' => $item->qty_order]);
    }

    // PUT /po/{id}/items/{itemId}/revise-qty -> KURANGI qty order karena PO direvisi customer.
    // Qty baru tidak boleh kurang dari yang sudah terkirim. Stok tidak disentuh (ini cuma data PO).
    // Qty dikurangi dari batch terakhir yang belum terkirim; status item dan PO dihitung ulang.
    public function reviseQty($id, $itemId, Request $request)
    {
        $po   = Po::findOrFail($id);
        $item = $po->items()->findOrFail($itemId);

        $data = $request->validate([
            'qty'        => 'required|integer|min:1',
            'keterangan' => 'required|string|max:255',
        ], ['keterangan.required' => 'Alasan revisi wajib diisi.']);

        $baru = (int) $data['qty'];
        $lama = (int) $item->qty_order;

        if ($baru >= $lama) {
            return response()->json(['message' => "Qty baru harus lebih kecil dari qty order sekarang ({$lama}). Untuk menambah qty pakai tombol Tambah Qty."], 422);
        }
        if ($baru < (int) $item->qty_delivered) {
            return response()->json(['message' => "Qty baru ({$baru}) tidak boleh kurang dari yang sudah terkirim ({$item->qty_delivered})."], 422);
        }

        DB::transaction(function () use ($item, $po, $baru, $lama) {
            // Kurangi dari batch paling belakang, hanya bagian yang belum terkirim
            $kurang = $lama - $baru;
            $batches = $item->batches()->reorder('batch_number', 'desc')->get();
            foreach ($batches as $batch) {
                if ($kurang <= 0) break;
                $bisa = min($kurang, $batch->qty - $batch->qty_delivered);
                if ($bisa <= 0) continue;
                $batch->qty -= $bisa;
                $kurang     -= $bisa;
                if ($batch->qty <= 0 && $batches->count() > 1) {
                    $batch->delete();
                } else {
                    $batch->save();
                }
            }

            $item->qty_order = $baru;
            $item->status = $item->qty_delivered >= $item->qty_order
                ? 'closed'
                : ($item->qty_delivered > 0 ? 'partial' : 'open');
            $item->save();

            $po->refreshStatus();
        });

        $po->refresh();
        $partNumber = $item->part->part_number ?? ('#' . $item->id);
        ActivityLogger::log(
            $request, 'update', 'Po', $po->id,
            "Revisi qty (kurangi) part {$partNumber} di PO {$po->po_number}: {$lama} -> {$baru} pcs. Alasan: " . trim($data['keterangan'])
        );

        $message = $po->status === 'closed'
            ? 'Qty berhasil direvisi. Semua part di PO ini sudah terpenuhi, PO sekarang Closed dan masuk tahap approval.'
            : 'Qty berhasil direvisi.';

        return response()->json(['message' => $message, 'qty_order' => $baru, 'po_status' => $po->status]);
    }

    // DELETE /po/{id}/items/{itemId} -> hapus part dari PO
    // Cuma boleh kalau PO belum closed DAN part-nya belum ada pengiriman sama sekali
    public function removeItem($id, $itemId, Request $request)
    {
        $po = Po::findOrFail($id);
        $item = $po->items()->findOrFail($itemId);

        if ($po->approvalStage() !== 'delivery') {
            return response()->json(['message' => 'PO ini sudah closed, part tidak bisa dihapus lagi.'], 422);
        }

        if ($item->qty_delivered > 0) {
            return response()->json(['message' => 'Part ini sudah ada pengiriman, tidak bisa dihapus.'], 422);
        }

        $label = $item->part->part_number ?? ('#' . $item->id);
        $item->delete();

        $po->refreshStatus();

        ActivityLogger::log($request, 'update', 'Po', $po->id, "Hapus part {$label} dari PO {$po->po_number}");

        return response()->json(['message' => 'Part berhasil dihapus']);
    }
}