<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Isi per box (standard pack) tiap part, dipakai nanti buat bikin label per box.
    // Nullable: part lama tetap aman, tinggal diisi bertahap.
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->unsignedInteger('qty_per_box')->nullable()->after('min_stock');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('qty_per_box');
        });
    }
};
