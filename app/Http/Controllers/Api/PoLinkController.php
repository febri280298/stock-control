<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Po;
use App\Models\PoItem;
use App\Models\SuratJalan;
use App\Models\Transaction;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Menyambungkan Surat Jalan (transaksi Keluar "Non-PO") ke PO. Dua mode:
//  - delivery    : SJ dibuat SEBELUM PO customer terbit. Barang dihitung sebagai terkirim di PO.
//  - replacement : barang yang terlanjur dicatat Non-PO ternyata kiriman ulang (replacement) untuk PO
//                  yang sudah closed. Stok TIDAK disentuh, progress PO TIDAK berubah.
// Role admin/pcd dicek di middleware route (routes/api.php).
class PoLinkController extends Controller
{
    // GET /surat-jalan/{id}/link-po-preview?po_id=&mode=  -> cek kecocokan, tanpa mengubah data
    public function preview(Request $request, $id)
    {
        $request->validate([
            'po_id' => 'required|exists:po,id',
            'mode'  => 'nullable|in:delivery,replacement',
        ]);

        $plan = $this->buildPlan((int) $id, (int) $request->po_id, $request->input('mode', 'delivery'));

        return response()->json($this->payload($plan));
    }

    // POST /surat-jalan/{id}/link-po  -> eksekusi (semua part terpilih, atau tidak sama sekali)
    public function link(Request $request, $id)
    {
        $request->validate([
            'po_id'      => 'required|exists:po,id',
            'mode'       => 'nullable|in:delivery,replacement',
            'part_ids'   => 'nullable|array',
            'part_ids.*' => 'integer',
            'keterangan' => 'required_if:mode,replacement|nullable|string|max:255',
        ], ['keterangan.required_if' => 'Alasan replacement wajib diisi.']);

        $mode    = $request->input('mode', 'delivery');
        $partIds = $mode === 'replacement' ? $request->input('part_ids') : null; // pilih part hanya untuk replacement

        $result = DB::transaction(function () use ($request, $id, $mode, $partIds) {
            $plan = $this->buildPlan((int) $id, (int) $request->po_id, $mode, $partIds);

            if (!$plan['can_link']) {
                return ['error' => $plan];
            }

            $sj = $plan['sj'];
            $po = $plan['po'];

            foreach ($plan['lines'] as $line) {
                $item = PoItem::findOrFail($line['po_item_id']);

                foreach ($plan['tx']->where('part_id', $line['part_id']) as $t) {
                    if ($mode === 'replacement') {
                        $alasan = trim((string) $request->keterangan);
                        $t->update([
                            'kategori_keluar' => 'replacement',
                            'po_item_id'      => $item->id,
                            'keterangan'      => trim((string) $t->keterangan) !== '' ? $t->keterangan . ' | ' . $alasan : $alasan,
                        ]);
                    } else {
                        $t->update(['kategori_keluar' => 'po', 'po_item_id' => $item->id]);
                    }
                }

                if ($mode === 'delivery') {
                    $item->addDelivery($line['qty']); // qty terkirim, batch, status item & PO
                }
                // replacement: sengaja TIDAK memanggil addDelivery dan TIDAK menyentuh stok
            }

            // No. PO di SJ diisi kalau masih kosong DAN semua transaksi Non-PO di SJ ikut tertaut
            // (kalau hanya sebagian part yang diubah, SJ bisa berisi barang untuk PO lain).
            $semuaTertaut = $plan['tx']->count() === $plan['eligible_total'];
            if (trim((string) $sj->no_po) === '' && $semuaTertaut) {
                $sj->update(['no_po' => $po->po_number]);
            }

            return ['ok' => $plan];
        });

        if (isset($result['error'])) {
            return response()->json($this->payload($result['error']), 422);
        }

        $plan  = $result['ok'];
        $label = $plan['sj']->no_surat_jalan ?: ('#' . $plan['sj']->id);
        $pcs   = array_sum(array_column($plan['lines'], 'qty'));

        if ($mode === 'replacement') {
            ActivityLogger::log(
                $request, 'link_replacement', 'SuratJalan', $plan['sj']->id,
                "Tandai Surat Jalan {$label} sebagai REPLACEMENT PO {$plan['po']->po_number} ({$plan['tx']->count()} transaksi, {$pcs} pcs). Alasan: " . trim((string) $request->keterangan)
            );
            $msg = "Transaksi di Surat Jalan {$label} ditandai REPLACEMENT untuk PO {$plan['po']->po_number}.";
        } else {
            ActivityLogger::log(
                $request, 'link_po', 'SuratJalan', $plan['sj']->id,
                "Tautkan Surat Jalan {$label} ke PO {$plan['po']->po_number} ({$plan['tx']->count()} transaksi, {$pcs} pcs)"
            );
            $msg = "Surat Jalan {$label} berhasil ditautkan ke PO {$plan['po']->po_number}.";
        }

        return response()->json(['message' => $msg]);
    }

    // Susun rencana: transaksi mana yang ikut, tiap part cocok ke item PO yang mana, dan apakah qty-nya muat.
    // $partIds (opsional, hanya replacement) = batasi ke part tertentu saja.
    private function buildPlan(int $sjId, int $poId, string $mode, ?array $partIds = null): array
    {
        $sj = SuratJalan::findOrFail($sjId);
        $po = Po::findOrFail($poId);

        $plan = [
            'sj' => $sj, 'po' => $po, 'mode' => $mode, 'lines' => [], 'tx' => collect(),
            'skipped' => 0, 'eligible_total' => 0, 'can_link' => false, 'message' => null,
        ];

        $sjPo = trim((string) $sj->no_po);
        if ($mode === 'delivery' && $sjPo !== '') {
            $plan['message'] = "Surat Jalan ini sudah punya No. PO ({$sj->no_po}), tidak bisa ditautkan lagi.";
            return $plan;
        }
        if ($mode === 'replacement' && $sjPo !== '' && $sjPo !== $po->po_number) {
            $plan['message'] = "No. PO di Surat Jalan ini ({$sj->no_po}) berbeda dengan PO yang dipilih ({$po->po_number}).";
            return $plan;
        }

        $ids = $sj->transaction_ids ?? [];

        // Hanya transaksi keluar yang belum terikat PO (Non-PO). Yang lain dilewati.
        $all = Transaction::with('part')
            ->whereIn('id', $ids)
            ->where('type', 'keluar')
            ->whereNull('po_item_id')
            ->where(fn ($q) => $q->whereNull('kategori_keluar')->orWhere('kategori_keluar', 'non_po'))
            ->orderBy('id')->get();

        $plan['eligible_total'] = $all->count();
        $plan['skipped']        = count($ids) - $all->count();

        if ($all->isEmpty()) {
            $plan['message'] = 'Tidak ada transaksi Keluar Non-PO di Surat Jalan ini yang bisa diproses.';
            return $plan;
        }

        $tx = $partIds === null ? $all : $all->whereIn('part_id', $partIds)->values();
        $plan['tx'] = $tx;

        if ($tx->isEmpty()) {
            $plan['message'] = 'Pilih minimal satu part.';
            return $plan;
        }

        $itemsByPart = PoItem::where('po_id', $po->id)->orderBy('id')->get()->groupBy('part_id');

        // Total replacement yang sudah tercatat per item PO (batas replacement = qty terkirim)
        $replByItem = Transaction::whereIn('po_item_id', $itemsByPart->flatten()->pluck('id'))
            ->where('type', 'keluar')->where('kategori_keluar', 'replacement')
            ->selectRaw('po_item_id, SUM(qty) as total')->groupBy('po_item_id')->pluck('total', 'po_item_id');

        $allOk = true;
        foreach ($tx->groupBy('part_id') as $partId => $rows) {
            $part = $rows->first()->part;
            $qty  = (int) $rows->sum('qty');

            $line = [
                'part_id' => (int) $partId, 'part_number' => $part->part_number ?? '', 'part_name' => $part->part_name ?? '',
                'qty' => $qty, 'po_item_id' => null, 'qty_order' => null, 'qty_delivered' => null, 'sisa' => null,
                'ok' => false, 'reason' => null,
            ];

            $candidates = $itemsByPart->get((int) $partId);
            if (!$candidates || $candidates->isEmpty()) {
                $line['reason'] = 'Part ini tidak ada di PO. Tambahkan dulu lewat Detail PO (Tambah Part).';
            } elseif ($mode === 'replacement') {
                // Item yang pernah terkirim; pilih yang paling longgar batas replacement-nya
                $item = $candidates->filter(fn ($it) => $it->qty_delivered > 0)
                    ->sortByDesc(fn ($it) => $it->qty_delivered - (int) ($replByItem[$it->id] ?? 0))->first();

                if (!$item) {
                    $line['reason'] = 'Part ini belum pernah terkirim di PO tersebut, jadi tidak ada yang bisa di-replace.';
                } else {
                    $maks = (int) $item->qty_delivered - (int) ($replByItem[$item->id] ?? 0);
                    $line['po_item_id']    = $item->id;
                    $line['qty_order']     = (int) $item->qty_order;
                    $line['qty_delivered'] = (int) $item->qty_delivered;
                    $line['sisa']          = $maks; // untuk replacement = sisa yang boleh di-replace

                    if ($qty > $maks) {
                        $line['reason'] = "Qty SJ ({$qty}) melebihi batas replacement ({$maks}; terkirim {$item->qty_delivered}).";
                    } else {
                        $line['ok'] = true;
                    }
                }
            } else {
                // Kalau part yang sama muncul lebih dari satu baris di PO, pakai yang masih punya sisa
                $item = $candidates->first(fn ($it) => $it->qty_order - $it->qty_delivered > 0) ?? $candidates->first();
                $sisa = (int) $item->qty_order - (int) $item->qty_delivered;

                $line['po_item_id']    = $item->id;
                $line['qty_order']     = (int) $item->qty_order;
                $line['qty_delivered'] = (int) $item->qty_delivered;
                $line['sisa']          = $sisa;

                if ($qty > $sisa) {
                    $line['reason'] = "Qty SJ ({$qty}) melebihi sisa PO ({$sisa}). Tambah qty dulu lewat Detail PO.";
                } else {
                    $line['ok'] = true;
                }
            }

            $allOk = $allOk && $line['ok'];
            $plan['lines'][] = $line;
        }

        $plan['can_link'] = $allOk;
        if (!$allOk) {
            $plan['message'] = 'Ada part yang belum cocok dengan PO. Perbaiki dulu, lalu coba lagi.';
        }

        return $plan;
    }

    private function payload(array $plan): array
    {
        return [
            'no_surat_jalan' => $plan['sj']->no_surat_jalan,
            'no_po_sj'       => $plan['sj']->no_po,
            'po_number'      => $plan['po']->po_number,
            'mode'           => $plan['mode'],
            'lines'          => $plan['lines'],
            'skipped_count'  => $plan['skipped'],
            'can_link'       => $plan['can_link'],
            'message'        => $plan['message'],
        ];
    }
}