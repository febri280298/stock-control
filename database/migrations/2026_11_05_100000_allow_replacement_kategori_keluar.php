<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Kategori keluar sekarang punya nilai ketiga: 'replacement' (selain 'po' dan 'non_po').
// Kolomnya dilebarkan jadi VARCHAR supaya aman, baik sebelumnya berupa string maupun enum.
// Data lama tidak berubah.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE transactions MODIFY kategori_keluar VARCHAR(20) NULL');
    }

    public function down(): void
    {
        // Tidak dikembalikan ke enum: nilai 'replacement' yang sudah tercatat bisa hilang/error.
    }
};
