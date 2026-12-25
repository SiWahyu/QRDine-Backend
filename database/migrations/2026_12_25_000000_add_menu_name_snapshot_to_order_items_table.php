<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('menu_name')->nullable()->after('menu_id');
        });

        DB::table('order_items')
            ->join('menus', 'menus.id', '=', 'order_items.menu_id')
            ->whereNull('order_items.menu_name')
            ->update([
                'order_items.menu_name' => DB::raw('menus.name'),
            ]);
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('menu_name');
        });
    }
};
