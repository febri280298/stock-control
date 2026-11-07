<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Part yang sudah dipakai di riwayat PO/transaksi gak bisa dihapus (riwayatnya harus utuh),
    // jadi "dihapus" = diarsipkan: archived_at terisi, part disembunyikan dari daftar dan dropdown.
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->after('min_stock');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('archived_at');
        });
    }
};
