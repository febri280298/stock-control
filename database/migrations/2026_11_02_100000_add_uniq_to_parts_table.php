<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Kode UNIQ per part (dirilis menjelang Mass Production). Nullable: part lama diisi bertahap.
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->string('uniq', 50)->nullable()->after('part_name');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('uniq');
        });
    }
};
