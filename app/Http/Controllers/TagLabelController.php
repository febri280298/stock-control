<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Po;
use App\Models\SuratJalan;
use App\Models\Transaction;
use App\Services\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Tag label per box, dihitung dari isi Surat Jalan + kolom "Isi per Box" (parts.qty_per_box).
// Role admin/pcd dicek di middleware route (lihat routes/api.php).
class TagLabelController extends Controller
{
    private const EVENTS     = ['LOCALIZATION', 'IMPROVEMENT', 'PROJECT'];
    private const ACTIVITIES = ['ENG TRY', 'LPE', '1A', 'MPT', 'SVP'];

    // Nama supplier di semua label dipatenkan, apa pun isi kolom supplier di Daftar Part
    private const LABEL_SUPPLIER = 'BONECOM TRICOM, PT';

    // Pengaman supaya PDF tidak jadi raksasa kalau ada qty besar dengan isi per box kecil
    private const MAX_TAGS = 400;

    private const MONTHS = [
        1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET', 4 => 'APRIL', 5 => 'MEI', 6 => 'JUNI',
        7 => 'JULI', 8 => 'AGUSTUS', 9 => 'SEPTEMBER', 10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER',
    ];

    // GET /surat-jalan/{id}/label-info -> bahan dialog Cetak Label: pilihan + rencana box per part
    public function info($id)
    {
        $sj   = SuratJalan::findOrFail($id);
        $plan = $this->buildPlan($sj);

        $models = Part::whereNotNull('model')->where('model', '!=', '')
            ->distinct()->orderBy('model')->pluck('model')->values()->all();

        $default = $this->suggestProject($plan) ?: ($sj->project ?: '');
        if ($default !== '' && !in_array($default, $models, true)) {
            array_unshift($models, $default);
        }

        $totalTags = array_sum(array_column($plan, 'box_count'));

        return response()->json([
            'no_surat_jalan'   => $sj->no_surat_jalan,
            'delivery_to'      => $sj->delivery_to,
            'date_text'        => $this->dateText($sj),
            'models'           => $models,
            'default_project'  => $default,
            'events'           => self::EVENTS,
            'activities'       => self::ACTIVITIES,
            'default_event'    => 'PROJECT',
            'default_activity' => 'MPT',
            'parts'            => $plan,
            'total_tags'       => $totalTags,
            'total_pages'      => (int) ceil($totalTags / 4),
            'unfilled_count'   => count(array_filter($plan, fn ($p) => $p['unfilled'])),
            'max_tags'         => self::MAX_TAGS,
        ]);
    }

    // POST /surat-jalan/{id}/label -> PDF tag (A4, 4 tag per lembar)
    public function generate(Request $request, $id)
    {
        $request->validate([
            'project'  => 'required|string|max:60',
            'event'    => 'required|in:' . implode(',', self::EVENTS),
            'activity' => 'required|in:' . implode(',', self::ACTIVITIES),
        ]);

        $sj   = SuratJalan::findOrFail($id);
        $plan = $this->buildPlan($sj);

        $tags = [];
        foreach ($plan as $p) {
            foreach ($p['boxes'] as $qty) {
                $tags[] = [
                    'part_number' => $p['part_number'],
                    'part_name'   => $p['part_name'],
                    'supplier'    => $p['supplier'],
                    'qty'         => $qty,
                ];
            }
        }

        if (!$tags) {
            return response()->json(['message' => 'Surat Jalan ini tidak punya item yang bisa dibuatkan label.'], 422);
        }
        if (count($tags) > self::MAX_TAGS) {
            return response()->json([
                'message' => 'Jumlah label terlalu banyak (' . count($tags) . ', maksimal ' . self::MAX_TAGS . '). Cek kolom Isi per Box part-nya, mungkin terlalu kecil.',
            ], 422);
        }

        $pdf = Pdf::loadView('pdf.tag-label', [
            'tags'     => $tags,
            'project'  => $request->project,
            'event'    => $request->event,
            'activity' => $request->activity,
            'date'     => $this->dateText($sj),
        ])->setPaper('a4', 'portrait')->output();

        $label = $sj->no_surat_jalan ?: ('SJ-' . $sj->id);
        ActivityLogger::log(
            $request, 'print_label', 'SuratJalan', $sj->id,
            "Cetak tag label Surat Jalan {$label}: " . count($tags) . " tag, project {$request->project}, event {$request->event}, activity {$request->activity}"
        );

        $filename = 'tag-label-' . trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $label), '-') . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    // ---------- Label per PO (dari Rekap PO / Detail PO) ----------
    // Label dibuat dari QTY ORDER tiap part di PO (tidak perlu nunggu barang di-out).
    // Status "sudah dibuatkan label" dicatat per item PO di po_items.label_qty.
    // mode 'belum' = hanya sisa qty yang belum dilabel, 'semua' = seluruh qty order (cetak ulang).
    private function poLabelRows(Po $po, string $mode)
    {
        $hasCol = Schema::hasColumn('po_items', 'label_qty');
        $rows = [];
        foreach ($po->items->load('part') as $it) {
            if (!$it->part) {
                continue;
            }
            $order = (int) $it->qty_order;
            $done  = $hasCol ? min((int) ($it->label_qty ?? 0), $order) : 0;
            $qty   = $mode === 'belum' ? max(0, $order - $done) : $order;
            if ($qty <= 0) {
                continue;
            }
            $rows[] = ['item_id' => $it->id, 'part' => $it->part, 'qty' => $qty];
        }

        return $rows;
    }

    // GET /po/{id}/label-info?mode=belum|semua -> bahan dialog Cetak Label
    public function poInfo(Request $request, $id)
    {
        $po   = Po::with('items')->findOrFail($id);
        $mode = $request->query('mode') === 'semua' ? 'semua' : 'belum';

        $plan = $this->planFromRows($this->poLabelRows($po, $mode));

        $models = Part::whereNotNull('model')->where('model', '!=', '')
            ->distinct()->orderBy('model')->pluck('model')->values()->all();

        $default = $this->suggestProject($plan) ?: ($po->project ?: '');
        if ($default !== '' && !in_array($default, $models, true)) {
            array_unshift($models, $default);
        }

        return response()->json([
            'po_number'        => $po->po_number,
            'mode'             => $mode,
            'count_belum'      => count($this->poLabelRows($po, 'belum')),
            'count_semua'      => count($this->poLabelRows($po, 'semua')),
            'models'           => $models,
            'default_project'  => $default,
            'events'           => self::EVENTS,
            'activities'       => self::ACTIVITIES,
            'default_event'    => 'PROJECT',
            'default_activity' => 'MPT',
            'default_date'     => now()->format('Y-m-d'),
            'parts'            => $plan,
            'max_tags'         => self::MAX_TAGS,
        ]);
    }

    // POST /po/{id}/label -> PDF tag; part yang dicetak ditandai "sudah dibuatkan label"
    public function poGenerate(Request $request, $id)
    {
        $request->validate([
            'project'    => 'required|string|max:60',
            'event'      => 'required|in:' . implode(',', self::EVENTS),
            'activity'   => 'required|in:' . implode(',', self::ACTIVITIES),
            'date'       => 'required|date',
            'mode'       => 'nullable|in:belum,semua',
            'item_ids'   => 'nullable|array|max:500',
            'item_ids.*' => 'integer',
        ]);

        $po   = Po::with('items')->findOrFail($id);
        $mode = $request->input('mode', 'belum');
        $rows = $this->poLabelRows($po, $mode);
        if ($request->filled('item_ids')) {
            $pick = array_map('intval', $request->item_ids);
            $rows = array_values(array_filter($rows, fn ($r) => in_array((int) $r['item_id'], $pick, true)));
        }
        $plan = $this->planFromRows($rows);

        $tags = [];
        foreach ($plan as $p) {
            foreach ($p['boxes'] as $qty) {
                $tags[] = [
                    'part_number' => $p['part_number'],
                    'part_name'   => $p['part_name'],
                    'supplier'    => $p['supplier'],
                    'qty'         => $qty,
                ];
            }
        }

        if (!$tags) {
            return response()->json([
                'message' => $mode === 'belum'
                    ? 'Semua part yang dipilih sudah dibuatkan label.'
                    : 'Tidak ada part yang bisa dibuatkan label.',
            ], 422);
        }
        if (count($tags) > self::MAX_TAGS) {
            return response()->json([
                'message' => 'Jumlah label terlalu banyak (' . count($tags) . ', maksimal ' . self::MAX_TAGS . '). Cek kolom Isi per Box part-nya, mungkin terlalu kecil.',
            ], 422);
        }

        $d = Carbon::parse($request->date);
        $pdf = Pdf::loadView('pdf.tag-label', [
            'tags'     => $tags,
            'project'  => $request->project,
            'event'    => $request->event,
            'activity' => $request->activity,
            'date'     => $d->format('j') . ' ' . self::MONTHS[(int) $d->format('n')] . ' ' . $d->format('Y'),
        ])->setPaper('a4', 'portrait')->output();

        // Tandai baru setelah PDF berhasil dibuat: seluruh qty order part itu dianggap sudah berlabel.
        if (Schema::hasColumn('po_items', 'label_qty')) {
            foreach ($po->items->whereIn('id', array_column($rows, 'item_id')) as $it) {
                DB::table('po_items')->where('id', $it->id)->update([
                    'label_qty'             => (int) $it->qty_order,
                    'label_printed_at'      => now(),
                    'label_printed_by_name' => $request->user()->name,
                ]);
            }
        }

        ActivityLogger::log(
            $request, 'print_label', 'Po', $po->id,
            "Cetak tag label PO {$po->po_number}: " . count($tags) . ' tag dari ' . count($rows) . ' part'
            . ($mode === 'semua' ? ' (cetak ulang)' : '')
            . ", project {$request->project}, event {$request->event}, activity {$request->activity}"
        );

        $filename = 'tag-label-PO-' . trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $po->po_number), '-') . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    // Satu baris per part (qty digabung kalau part yang sama muncul lebih dari sekali di SJ),
    // lalu dipecah per box: box penuh sebesar isi per box, sisanya masuk box terakhir.
    // Part yang isi per box-nya belum diisi dianggap 1 box penuh (ditandai unfilled).
    private function buildPlan(SuratJalan $sj): array
    {
        $ids = $sj->transaction_ids ?? [];
        if (!$ids) {
            return [];
        }

        $items = Transaction::with('part')->whereIn('id', $ids)->orderBy('id')->get();

        return $this->planFromTransactions($items);
    }

    // Label per Surat Jalan: qty digabung per part dari transaksi.
    private function planFromTransactions($items): array
    {
        $byPart = [];
        foreach ($items as $t) {
            if (!$t->part || (int) $t->qty <= 0) {
                continue;
            }
            $byPart[$t->part_id] ??= ['item_id' => null, 'part' => $t->part, 'qty' => 0];
            $byPart[$t->part_id]['qty'] += (int) $t->qty;
        }

        return $this->planFromRows($byPart);
    }

    // Dipakai bersama: tiap baris ['item_id', 'part', 'qty'] dipecah per box.
    private function planFromRows(array $byPart): array
    {
        $plan = [];
        foreach ($byPart as $row) {
            $part = $row['part'];
            $qty  = $row['qty'];
            $per  = (int) ($part->qty_per_box ?? 0);

            $boxes = [];
            if ($per > 0) {
                $boxes = array_fill(0, intdiv($qty, $per), $per);
                if ($qty % $per > 0) {
                    $boxes[] = $qty % $per;
                }
            } else {
                $boxes[] = $qty;
            }

            $plan[] = [
                'item_id'     => $row['item_id'] ?? null,
                'part_number' => $part->part_number,
                'part_name'   => $part->part_name,
                'model'       => $part->model,
                'supplier'    => self::LABEL_SUPPLIER,
                'qty'         => $qty,
                'qty_per_box' => $per > 0 ? $per : null,
                'unfilled'    => $per <= 0,
                'boxes'       => $boxes,
                'box_count'   => count($boxes),
                'breakdown'   => $this->breakdown($boxes),
            ];
        }

        return $plan;
    }

    // [4,4,2] -> "4 + 4 + 2"; [4 x 25, 2] -> "25 x 4 + 2"
    private function breakdown(array $boxes): string
    {
        if (count($boxes) <= 6) {
            return implode(' + ', $boxes);
        }
        $per  = $boxes[0];
        $full = count(array_filter($boxes, fn ($b) => $b === $per));
        $rest = array_slice($boxes, $full);

        return $full . ' x ' . $per . ($rest ? ' + ' . implode(' + ', $rest) : '');
    }

    // Model (737D, 5P45, ...) yang paling banyak muncul di part-part SJ ini
    private function suggestProject(array $plan): ?string
    {
        $count = [];
        foreach ($plan as $p) {
            $m = trim((string) ($p['model'] ?? ''));
            if ($m !== '') {
                $count[$m] = ($count[$m] ?? 0) + 1;
            }
        }
        if (!$count) {
            return null;
        }
        arsort($count);

        return (string) array_key_first($count);
    }

    // Tanggal Surat Jalan -> "24 OKTOBER 2026" (cadangan: tanggal SJ dibuat)
    private function dateText(SuratJalan $sj): string
    {
        $d = $sj->date ?: $sj->created_at;
        if (!$d) {
            return '';
        }

        return $d->format('j') . ' ' . self::MONTHS[(int) $d->format('n')] . ' ' . $d->format('Y');
    }
}