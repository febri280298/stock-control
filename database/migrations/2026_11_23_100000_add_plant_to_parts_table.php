<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            // Plant tujuan pengiriman part ini (contoh: "TBINA Karawang Plant"). Kosong = belum diisi.
            $table->string('plant', 60)->nullable()->after('supplier');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('plant');
        });
    }
};
