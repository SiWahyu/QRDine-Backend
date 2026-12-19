<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('restaurant_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->foreignId('restaurant_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('restaurant_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->nullOnDelete();
        });

        $firstRestaurantId = DB::table('restaurants')->min('id');

        if ($firstRestaurantId !== null) {
            DB::table('categories')
                ->whereNull('restaurant_id')
                ->update(['restaurant_id' => $firstRestaurantId]);

            DB::table('menus')
                ->whereNull('restaurant_id')
                ->update(['restaurant_id' => $firstRestaurantId]);

            DB::table('users')
                ->whereNull('restaurant_id')
                ->update(['restaurant_id' => $firstRestaurantId]);
        }

        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('restaurant_id')->nullable(false)->change();
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->foreignId('restaurant_id')->nullable(false)->change();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique('categories_name_unique');
            $table->dropUnique('categories_slug_unique');
            $table->unique(['restaurant_id', 'name']);
            $table->unique(['restaurant_id', 'slug']);
            $table->softDeletes();
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->dropUnique('menus_name_unique');
            $table->dropUnique('menus_slug_unique');
            $table->unique(['restaurant_id', 'name']);
            $table->unique(['restaurant_id', 'slug']);
            $table->softDeletes();
        });

        Schema::table('tables', function (Blueprint $table) {
            $table->dropUnique('tables_number_unique');
            $table->softDeletes();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['menu_id']);
            $table->foreign('menu_id')
                ->references('id')
                ->on('menus')
                ->restrictOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['table_id']);
            $table->foreign('table_id')
                ->references('id')
                ->on('tables')
                ->restrictOnDelete();

            $table->index(['restaurant_id', 'status', 'created_at']);
            $table->index(['payment_status', 'payment_expired_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['restaurant_id', 'status', 'created_at']);
            $table->dropIndex(['payment_status', 'payment_expired_at']);
            $table->dropForeign(['table_id']);
            $table->foreign('table_id')
                ->references('id')
                ->on('tables')
                ->cascadeOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['menu_id']);
            $table->foreign('menu_id')
                ->references('id')
                ->on('menus')
                ->cascadeOnDelete();
        });

        Schema::table('tables', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->unique('number');
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->dropUnique(['restaurant_id', 'name']);
            $table->dropUnique(['restaurant_id', 'slug']);
            $table->unique('name');
            $table->unique('slug');
            $table->dropSoftDeletes();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['restaurant_id', 'name']);
            $table->dropUnique(['restaurant_id', 'slug']);
            $table->unique('name');
            $table->unique('slug');
            $table->dropSoftDeletes();
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->dropForeign(['restaurant_id']);
            $table->dropColumn('restaurant_id');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropForeign(['restaurant_id']);
            $table->dropColumn('restaurant_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['restaurant_id']);
            $table->dropColumn('restaurant_id');
        });
    }
};
