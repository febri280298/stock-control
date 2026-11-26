<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PoItem;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\PartsImport;

class PartController extends Controller
{
    // Role sudah dicek di routes/api.php lewat middleware 'role:...',
    // jadi controller ini fokus ke logic aja, ga perlu cek ulang di sini.

    public function index(Request $request)
    {
        // Part yang diarsipkan disembunyikan dari semua daftar & dropdown.
        // ?archived=1 (cuma admin/pcd) menampilkan khusus yang diarsipkan.
        $role     = $request->user()->role ?? 'user';
        $archived = $request->boolean('archived') && in_array($role, ['admin', 'pcd']);

        $parts = Part::query()
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('model')->orderBy('commodity')->get();
        $canSeePrice = in_array($request->user()->role ?? 'user', ['admin', 'marketing']);

        if (!$canSeePrice) {
            $parts->makeHidden(['price', 'price_valid_from', 'price_valid_until', 'tarikan_sales']);
        }

        return response()->json($parts);
    }

    public function store(Request $request)
    {
        if ($request->filled('part_number') && Part::where('part_number', $request->part_number)->whereNotNull('archived_at')->exists()) {
            return response()->json([
                'message' => "Part number {$request->part_number} sudah ada di arsip. Buka Daftar Part > Tampilkan arsip, lalu pulihkan part-nya.",
            ], 422);
        }

        $request->validate([
            'commodity'   => 'required|string',
            'part_name'   => 'required|string',
            'part_number' => 'required|string|unique:parts,part_number',
            'supplier'    => 'nullable|string',
            'stock'       => 'integer|min:0',
            'min_stock'   => 'integer|min:1',
            'qty_per_box' => 'nullable|integer|min:1',
            'uniq'        => 'nullable|string|max:50',
            'plant'       => 'nullable|string|max:60',
        ]);

        $part = Part::create([
            'model'       => $request->model,
            'commodity'   => $request->commodity,
            'part_name'   => $request->part_name,
            'part_number' => $request->part_number,
            'supplier'    => $request->supplier,
            'stock'       => $request->stock ?? 0,
            'min_stock'   => $request->min_stock ?? 1,
            'qty_per_box' => $request->qty_per_box,
            'uniq'        => $request->filled('uniq') ? trim($request->uniq) : null,
            'plant'       => $request->filled('plant') ? trim($request->plant) : null,
        ]);

        ActivityLogger::log($request, 'create', 'Part', $part->id, "Menambahkan part baru {$part->part_number} - {$part->part_name}");

        return response()->json(['message' => 'Part ditambahkan', 'id' => $part->id], 201);
    }

    // PUT /parts/{id} -> edit data part (part number/nama boleh diganti, ID & histori tetap nyambung)
    public function update(Request $request, $id)
    {
        $part = Part::findOrFail($id);

        $request->validate([
            'commodity'   => 'required|string',
            'part_name'   => 'required|string',
            'part_number' => 'required|string|unique:parts,part_number,' . $part->id,
            'model'       => 'nullable|string',
            'supplier'    => 'nullable|string',
            'min_stock'   => 'integer|min:1',
            'qty_per_box' => 'nullable|integer|min:1',
            'uniq'        => 'nullable|string|max:50',
            'plant'       => 'nullable|string|max:60',
        ]);

        $before = $part->only(['part_number', 'part_name', 'model', 'commodity', 'supplier', 'min_stock', 'qty_per_box', 'uniq', 'plant']);

        $part->update([
            'part_number' => $request->part_number,
            'part_name'   => $request->part_name,
            'model'       => $request->model,
            'commodity'   => $request->commodity,
            'supplier'    => $request->supplier,
            'min_stock'   => $request->min_stock ?? $part->min_stock,
            'qty_per_box' => $request->qty_per_box,
            'uniq'        => $request->filled('uniq') ? trim($request->uniq) : null,
            'plant'       => $request->filled('plant') ? trim($request->plant) : null,
        ]);

        ActivityLogger::log(
            $request, 'update', 'Part', $part->id,
            "Update data part: {$before['part_number']} -> {$part->part_number}",
            ['before' => $before, 'after' => $part->only(['part_number', 'part_name', 'model', 'commodity', 'supplier', 'min_stock', 'qty_per_box', 'uniq', 'plant'])]
        );

        return response()->json(['message' => 'Part berhasil diupdate', 'part' => $part]);
    }

    // DELETE /parts/{id}
    // - Part yang belum pernah dipakai: dihapus permanen.
    // - Part yang sudah ada di riwayat PO/transaksi: DIARSIPKAN (disembunyikan), riwayatnya tetap utuh.
    public function destroy(Request $request, $id)
    {
        $part = Part::findOrFail($id);
        $label = "{$part->part_number} - {$part->part_name}";

        if ($part->archived_at) {
            return response()->json(['message' => "Part {$label} sudah diarsipkan."], 422);
        }

        try {
            $part->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            return $this->archive($request, $part, $label);
        }

        ActivityLogger::log($request, 'delete', 'Part', $id, "Menghapus part {$label}");

        return response()->json(['message' => 'Part dihapus']);
    }

    private function archive(Request $request, Part $part, string $label)
    {
        if ((int) $part->stock > 0) {
            return response()->json([
                'message' => "Part {$label} sudah dipakai di riwayat, jadi tidak bisa dihapus. Diarsipkan juga belum bisa karena stoknya masih {$part->stock}. Kosongkan stoknya dulu, lalu coba lagi.",
            ], 422);
        }

        $openPos = PoItem::where('part_id', $part->id)
            ->whereHas('po', fn ($q) => $q->where('status', '!=', 'closed'))
            ->with('po')->get()->pluck('po.po_number')->unique()->values();

        if ($openPos->isNotEmpty()) {
            return response()->json([
                'message' => "Part {$label} masih ada di PO yang belum Closed: " . $openPos->take(5)->implode(', ') . ($openPos->count() > 5 ? ' ...' : '') . '. Selesaikan PO itu dulu.',
            ], 422);
        }

        $part->archived_at = now();
        $part->save();

        ActivityLogger::log($request, 'archive', 'Part', $part->id, "Mengarsipkan part {$label} (sudah dipakai di riwayat PO/transaksi)");

        return response()->json([
            'message'  => "Part {$label} sudah dipakai di riwayat PO/transaksi, jadi diarsipkan (disembunyikan), bukan dihapus. Riwayatnya tetap utuh.",
            'archived' => true,
        ]);
    }

    // POST /parts/{id}/restore -> pulihkan part yang diarsipkan (role dicek di middleware route)
    public function restore(Request $request, $id)
    {
        $part = Part::findOrFail($id);

        if (!$part->archived_at) {
            return response()->json(['message' => 'Part ini tidak sedang diarsipkan.'], 422);
        }

        $part->archived_at = null;
        $part->save();

        ActivityLogger::log($request, 'restore', 'Part', $part->id, "Memulihkan part {$part->part_number} - {$part->part_name} dari arsip");

        return response()->json(['message' => 'Part dipulihkan']);
    }

    // PUT /parts/{id}/price -> update harga part (role dicek di middleware route)
    public function updatePrice(Request $request, $id)
    {
        $part = Part::findOrFail($id);

        $request->validate([
            'price'              => 'required|numeric|min:0',
            'price_valid_from'   => 'required|date',
            'price_valid_until'  => 'required|date|after_or_equal:price_valid_from',
            'tarikan_sales'      => 'nullable|numeric|min:0',
        ]);

        $before = $part->only(['price', 'price_valid_from', 'price_valid_until', 'tarikan_sales']);

        $part->update([
            'price'              => $request->price,
            'price_valid_from'   => $request->price_valid_from,
            'price_valid_until'  => $request->price_valid_until,
            'tarikan_sales'      => $request->tarikan_sales,
        ]);

        ActivityLogger::log(
            $request, 'update_price', 'Part', $part->id,
            "Update price part {$part->part_number} jadi Rp" . number_format($request->price, 0, ',', '.'),
            ['before' => $before, 'after' => $part->only(['price', 'price_valid_from', 'price_valid_until', 'tarikan_sales'])]
        );

        return response()->json(['message' => 'Price berhasil diupdate', 'part' => $part]);
    }

    // POST /parts/import-price -> bulk update harga dari Excel (dicocokkan by part_number)
    public function importPrice(Request $request)
    {
        $request->validate([
            'items' => 'required|array|min:1',
        ]);

        $updated = 0;
        $notFound = [];
        $invalid = [];
        $updatedPns = [];

        foreach ($request->items as $item) {
            $pn = $item['part_number'] ?? null;
            if (!$pn) {
                continue;
            }

            $validator = \Illuminate\Support\Facades\Validator::make($item, [
                'part_number'        => 'required|string',
                'price'              => 'required|numeric|min:0',
                'price_valid_from'   => 'required|date',
                'price_valid_until'  => 'required|date|after_or_equal:price_valid_from',
                'tarikan_sales'      => 'nullable|numeric|min:0',
            ]);

            if ($validator->fails()) {
                $invalid[] = $pn . ' (' . implode('; ', $validator->errors()->all()) . ')';
                continue;
            }

            $part = Part::where('part_number', $pn)->first();
            if (!$part) {
                $notFound[] = $pn;
                continue;
            }

            $part->update([
                'price'             => $item['price'],
                'price_valid_from'  => $item['price_valid_from'],
                'price_valid_until' => $item['price_valid_until'],
                'tarikan_sales'     => $item['tarikan_sales'] ?? null,
            ]);
            $updated++;
            $updatedPns[] = $pn;
        }

        $message = $updated . ' part berhasil diupdate harganya.';
        if ($notFound) {
            $shown = array_slice($notFound, 0, 10);
            $message .= ' | Part number tidak ditemukan: ' . implode(', ', $shown) . (count($notFound) > 10 ? ' ...' : '');
        }
        if ($invalid) {
            $shownInvalid = array_slice($invalid, 0, 10);
            $message .= ' | Data tidak valid (dilewati): ' . implode(', ', $shownInvalid) . (count($invalid) > 10 ? ' ...' : '');
        }

        if ($updated > 0) {
            ActivityLogger::log(
                $request, 'import_price', 'Part', null,
                "Bulk import price ({$updated} part terupdate)",
                ['part_numbers' => $updatedPns, 'not_found' => $notFound, 'invalid' => $invalid]
            );
        }

        return response()->json(['message' => $message, 'updated' => $updated, 'not_found' => $notFound, 'invalid' => $invalid]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv',
        ]);

        $import = new PartsImport();

        try {
            Excel::import($import, $request->file('file'));
        } catch (\Exception $e) {
            return response()->json(['message' => 'Import gagal: ' . $e->getMessage()], 500);
        }

        $failures = $import->failures();

        if ($failures->count() > 0) {
            $errorMsgs = $failures->map(function ($f) {
                return 'Baris ' . $f->row() . ': ' . implode(', ', $f->errors());
            })->take(10)->implode(' | ');

            return response()->json([
                'message' => $failures->count() . ' baris gagal diimport (biasanya PN duplikat atau kolom wajib kosong). Contoh: ' . $errorMsgs,
            ], 422);
        }

        ActivityLogger::log($request, 'import', 'Part', null, 'Import part baru dari Excel');

        return response()->json(['message' => 'Import berhasil! Semua part berhasil ditambahkan.']);
    }
}