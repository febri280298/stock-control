<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('po_items', function (Blueprint $table) {
            // Qty yang sudah dibuatkan label. Label sekarang dibuat dari qty order (tidak perlu nunggu Out).
            $table->unsignedInteger('label_qty')->default(0);
            $table->timestamp('label_printed_at')->nullable();
            $table->string('label_printed_by_name', 100)->nullable();
        });

        // Tandai otomatis label lama (sistem berbasis Out): qty out yang sudah dicetak, maksimal sebesar qty order.
        if (Schema::hasColumn('transactions', 'label_printed_at')) {
            $rows = DB::table('transactions')
                ->where('type', 'keluar')->whereNotNull('po_item_id')->whereNotNull('label_printed_at')
                ->selectRaw('po_item_id, SUM(qty) as qty_done, MAX(label_printed_at) as last_at, MAX(label_printed_by_name) as by_name')
                ->groupBy('po_item_id')->get();

            foreach ($rows as $r) {
                $item = DB::table('po_items')->where('id', $r->po_item_id)->first();
                if (!$item) {
                    continue;
                }
                DB::table('po_items')->where('id', $item->id)->update([
                    'label_qty'             => min((int) $r->qty_done, (int) $item->qty_order),
                    'label_printed_at'      => $r->last_at,
                    'label_printed_by_name' => $r->by_name,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('po_items', function (Blueprint $table) {
            $table->dropColumn(['label_qty', 'label_printed_at', 'label_printed_by_name']);
        });
    }
};
