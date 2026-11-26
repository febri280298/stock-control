<?php

namespace App\Http\Controllers;

use App\Models\Po;
use App\Models\SuratJalan;
use App\Models\Transaction;
use App\Services\ActivityLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SuratJalanController extends Controller
{
    public function generate(Request $request)
    {
        $request->validate([
            'ids'             => 'required|array|min:1',
            'delivery_to'     => 'nullable|string',
            'date'            => 'nullable|string',
            'project'         => 'nullable|string',
            'no_po'           => 'nullable|string',
            'no_surat_jalan'  => 'nullable|string',
        ]);

        $items = Transaction::with('part')
            ->whereIn('id', $request->ids)
            ->orderBy('id')
            ->get();

        // Satu Surat Jalan hanya untuk satu customer/plant. Part tanpa plant boleh ikut plant mana saja.
        $plants = $items->map(fn ($t) => trim((string) ($t->part->plant ?? '')))
            ->filter()->unique()->values();
        if ($plants->count() > 1) {
            return response()->json([
                'message' => 'Satu Surat Jalan hanya untuk satu customer/plant. Barang yang dipilih untuk: ' . $plants->implode(', ') . '. Pisahkan dulu per customer.',
            ], 422);
        }

        $date = $request->date
            ? date('d-m-Y', strtotime($request->date))
            : '';

        // Form FM-PCD-002 digambar ulang di resources/views/pdf/surat-jalan.blade.php,
        // jadi tidak lagi bergantung pada file template PDF. Pengepasan teks panjang
        // ditangani App\Support\PdfText memakai metrik font asli.
        $pdfContent = Pdf::loadView('pdf.surat-jalan', [
            'items'       => $items,
            'delivery_to' => $request->delivery_to ?: '',
            'date'        => $date,
            'no'          => $request->no_surat_jalan ?: '',
            'project'     => $request->project ?: '',
            'no_po'       => $request->no_po ?: '',
        ])->setPaper('letter', 'portrait')->output();

        $filename = 'surat-jalan-' . now()->format('Ymd-His') . '.pdf';

        // Simpan file PDF-nya di server, biar bisa diunduh ulang nanti tanpa perlu
        // generate ulang (dan isinya tetap persis sama seperti saat pertama dicetak).
        $storedPath = 'surat_jalan/' . $filename;
        Storage::disk('local')->put($storedPath, $pdfContent);

        $suratJalan = SuratJalan::create([
            'no_surat_jalan'  => $request->no_surat_jalan,
            'delivery_to'     => $request->delivery_to,
            'date'            => $request->date ?: null,
            'project'         => $request->project,
            'no_po'           => $request->no_po,
            'transaction_ids' => $request->ids,
            'file_path'       => $storedPath,
            'user_id'         => $request->user()->id,
            'user_name'       => $request->user()->name ?? '-',
        ]);

        ActivityLogger::log(
            $request, 'create', 'SuratJalan', $suratJalan->id,
            "Generate Surat Jalan {$request->no_surat_jalan} untuk {$request->delivery_to} (" . count($request->ids) . ' item)'
        );

        return response($pdfContent, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    // GET /po/{id}/pending-surat-jalan -> transaksi keluar dari PO ini yang belum pernah dibuatkan surat jalan
    public function pendingSuratJalan($poId)
    {
        $po = Po::findOrFail($poId);

        // Kumpulin semua transaction_id yang udah pernah kepake di surat jalan manapun,
        // biar transaksi yang udah ada surat jalannya gak dobel ke-include lagi.
        $usedIds = SuratJalan::pluck('transaction_ids')
            ->filter()
            ->flatten()
            ->values()
            ->all();

        $pending = Transaction::whereHas('poItem', function ($q) use ($poId) {
                $q->where('po_id', $poId);
            })
            ->where('type', 'keluar')
            ->where('kategori_keluar', 'po')
            ->whereNotIn('id', $usedIds)
            ->orderBy('id')
            ->pluck('id');

        return response()->json([
            'count'           => $pending->count(),
            'transaction_ids' => $pending->values(),
            'po_number'       => $po->po_number,
        ]);
    }

    // GET /surat-jalan -> daftar semua surat jalan yang pernah di-generate
    public function index()
    {
        return response()->json(
            SuratJalan::with('user')->orderBy('created_at', 'desc')->get()->map(function ($sj) {
                return [
                    'id'             => $sj->id,
                    'no_surat_jalan' => $sj->no_surat_jalan,
                    'delivery_to'    => $sj->delivery_to,
                    'date'           => $sj->date ? $sj->date->format('Y-m-d') : null,
                    'project'        => $sj->project,
                    'no_po'          => $sj->no_po,
                    'item_count'     => count($sj->transaction_ids ?? []),
                    'created_by'     => $sj->user->name ?? $sj->user_name ?? '-',
                    'created_at'     => $sj->created_at,
                    'returned_at'    => $sj->returned_at ? $sj->returned_at->format('Y-m-d') : null,
                    'returned_by'    => $sj->returned_by_name,
                ];
            })
        );
    }

    // PUT /surat-jalan/{id} -> edit data Surat Jalan (No. SJ, tujuan, tanggal, project).
    // Cuma ngubah data di sistem; file PDF yang sudah pernah dicetak TIDAK ikut berubah.
    public function update(Request $request, $id)
    {
        $request->validate([
            'no_surat_jalan' => 'nullable|string|max:100',
            'delivery_to'    => 'nullable|string|max:255',
            'date'           => 'nullable|date',
            'project'        => 'nullable|string|max:255',
        ]);

        $sj = SuratJalan::findOrFail($id);

        $snapshot = fn ($m) => [
            'no_surat_jalan' => $m->no_surat_jalan,
            'delivery_to'    => $m->delivery_to,
            'date'           => $m->date ? $m->date->format('Y-m-d') : null,
            'project'        => $m->project,
        ];
        $before = $snapshot($sj);

        $sj->update($request->only(['no_surat_jalan', 'delivery_to', 'date', 'project']));
        $sj->refresh();
        $after = $snapshot($sj);

        ActivityLogger::log(
            $request, 'update', 'SuratJalan', $sj->id,
            'Edit data Surat Jalan ' . ($after['no_surat_jalan'] ?: ('#' . $sj->id)),
            ['before' => $before, 'after' => $after]
        );

        return response()->json(['message' => 'Surat Jalan berhasil diupdate']);
    }

    // PUT /surat-jalan/{id}/returned -> tandai Surat Jalan sudah kembali (tanggal dipilih manual)
    public function markReturned(Request $request, $id)
    {
        $request->validate(['returned_at' => 'required|date']);

        $sj = SuratJalan::findOrFail($id);
        $sj->update([
            'returned_at'      => $request->returned_at,
            'returned_by'      => $request->user()->id,
            'returned_by_name' => $request->user()->name ?? '-',
        ]);

        ActivityLogger::log(
            $request, 'update', 'SuratJalan', $sj->id,
            "Tandai Surat Jalan {$sj->no_surat_jalan} sudah kembali (tgl {$request->returned_at})"
        );

        return response()->json(['message' => 'Surat Jalan ditandai sudah kembali']);
    }

    // DELETE /surat-jalan/{id}/returned -> batalkan penandaan kembali (misal salah klik)
    public function unmarkReturned(Request $request, $id)
    {
        $sj = SuratJalan::findOrFail($id);
        $sj->update(['returned_at' => null, 'returned_by' => null, 'returned_by_name' => null]);

        ActivityLogger::log(
            $request, 'update', 'SuratJalan', $sj->id,
            "Batalkan penandaan kembali Surat Jalan {$sj->no_surat_jalan}"
        );

        return response()->json(['message' => 'Penandaan kembali dibatalkan']);
    }

    // DELETE /surat-jalan/{id} -> hapus Surat Jalan (misal dobel). Transaksinya TIDAK ikut dihapus.
// File PDF dipindah ke folder surat_jalan_deleted, bukan dihapus permanen.
public function destroy(Request $request, $id)
{
    $sj = SuratJalan::findOrFail($id);
    $label = $sj->no_surat_jalan ?: ('#' . $sj->id);

    $snapshot = [
        'no_surat_jalan'  => $sj->no_surat_jalan,
        'delivery_to'     => $sj->delivery_to,
        'date'            => $sj->date ? $sj->date->format('Y-m-d') : null,
        'project'         => $sj->project,
        'no_po'           => $sj->no_po,
        'transaction_ids' => $sj->transaction_ids,
        'file_path'       => $sj->file_path,
        'returned_at'     => $sj->returned_at ? $sj->returned_at->format('Y-m-d') : null,
    ];

    if ($sj->file_path && Storage::disk('local')->exists($sj->file_path)) {
        Storage::disk('local')->move($sj->file_path, 'surat_jalan_deleted/' . basename($sj->file_path));
    }

    $sj->delete();

    ActivityLogger::log(
        $request, 'delete', 'SuratJalan', $id,
        "Menghapus Surat Jalan {$label} untuk " . ($snapshot['delivery_to'] ?: '-'),
        ['before' => $snapshot]
    );

    return response()->json(['message' => 'Surat Jalan dihapus']);
}

    // GET /surat-jalan/{id}/download -> download ulang PDF yang sudah pernah dibuat
    public function download($id)
    {
        $sj = SuratJalan::findOrFail($id);

        if (!Storage::disk('local')->exists($sj->file_path)) {
            return response()->json(['message' => 'File PDF sudah tidak ada di server'], 404);
        }

        $filename = basename($sj->file_path);

        return response(Storage::disk('local')->get($sj->file_path), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }
}