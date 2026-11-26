<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Terisi saat barang keluar ini sudah dicetak tag label-nya dari Rekap PO.
            // NULL = belum dibuatkan label. Transaksi lama otomatis berstatus belum dibuatkan label.
            $table->timestamp('label_printed_at')->nullable();
            $table->string('label_printed_by_name', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['label_printed_at', 'label_printed_by_name']);
        });
    }
};
