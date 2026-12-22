<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
            $table->boolean('is_active')->default(true)->after('slug');
            $table->foreignId('owner_id')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
            $table->string('timezone')->default('Asia/Jakarta')->after('owner_id');
        });

        $this->backfillSlugs();
        $this->backfillOwners();

        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('slug')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropForeign(['owner_id']);
        });

        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropUnique(['slug']);
        });

        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn(['slug', 'is_active', 'owner_id', 'timezone']);
        });
    }

    private function backfillSlugs(): void
    {
        $used = [];

        foreach (DB::table('restaurants')->orderBy('id')->get(['id', 'name']) as $restaurant) {
            $base = Str::slug((string) $restaurant->name);

            if ($base === '') {
                $base = 'restaurant';
            }

            $slug = $base;
            $suffix = 1;

            while (isset($used[$slug])) {
                $suffix++;
                $slug = $base.'-'.$suffix;
            }

            $used[$slug] = true;

            DB::table('restaurants')
                ->where('id', $restaurant->id)
                ->update(['slug' => $slug]);
        }
    }

    private function backfillOwners(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('model_has_roles')) {
            return;
        }

        foreach (DB::table('restaurants')->orderBy('id')->get(['id']) as $restaurant) {
            $ownerId = DB::table('users')
                ->join('model_has_roles', function ($join) {
                    $join->on('model_has_roles.model_id', '=', 'users.id')
                        ->where('model_has_roles.model_type', '=', User::class);
                })
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('users.restaurant_id', $restaurant->id)
                ->whereIn('roles.name', ['owner', 'admin'])
                ->where('roles.guard_name', 'web')
                ->orderByRaw("CASE WHEN roles.name = 'owner' THEN 0 ELSE 1 END")
                ->orderBy('users.id')
                ->value('users.id');

            if ($ownerId !== null) {
                DB::table('restaurants')
                    ->where('id', $restaurant->id)
                    ->update(['owner_id' => $ownerId]);
            }
        }
    }
};
