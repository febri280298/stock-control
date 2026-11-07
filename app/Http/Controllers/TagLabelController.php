<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\SuratJalan;
use App\Models\Transaction;
use App\Services\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

// Tag label per box, dihitung dari isi Surat Jalan + kolom "Isi per Box" (parts.qty_per_box).
// Role admin/pcd dicek di middleware route (lihat routes/api.php).
class TagLabelController extends Controller
{
    private const EVENTS     = ['LOCALIZATION', 'IMPROVEMENT', 'PROJECT'];
    private const ACTIVITIES = ['ENG TRY', 'LPE', '1A', 'MPT', 'SVP'];

    // Supplier cadangan kalau data part tidak punya supplier
    private const FALLBACK_SUPPLIER = 'PT. BTI';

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

        $byPart = [];
        foreach ($items as $t) {
            if (!$t->part || (int) $t->qty <= 0) {
                continue;
            }
            $byPart[$t->part_id] ??= ['part' => $t->part, 'qty' => 0];
            $byPart[$t->part_id]['qty'] += (int) $t->qty;
        }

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
                'part_number' => $part->part_number,
                'part_name'   => $part->part_name,
                'model'       => $part->model,
                'supplier'    => $part->supplier ?: self::FALLBACK_SUPPLIER,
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
