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
            $table->string('station', 20)->default('kitchen')->after('name');
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('name');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('discount_type', 10)->nullable()->after('original_total');
            $table->unsignedInteger('discount_value')->nullable()->after('discount_type');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('discount_value');
            $table->string('discount_reason', 120)->nullable()->after('discount_amount');
            $table->foreignId('discount_by')->nullable()->after('discount_reason')->constrained('users')->nullOnDelete();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('service_type', 20)->nullable()->after('qty');
        });

        Schema::table('order_refunds', function (Blueprint $table) {
            $table->string('method', 20)->default('cash')->after('amount');
        });

        DB::table('payments')->where('method', 'card')->update(['method' => 'debit']);

        $this->remapLegacyCategories();
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_by');
            $table->dropColumn(['discount_type', 'discount_value', 'discount_amount', 'discount_reason']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('service_type');
        });

        Schema::table('order_refunds', function (Blueprint $table) {
            $table->dropColumn('method');
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('station');
        });

        DB::table('payments')->where('method', 'debit')->update(['method' => 'card']);
    }

    /**
     * Pindahkan data kategori lama (Coffee Signature, Nasi Goreng Series, dst.)
     * ke enam kategori station v2 tanpa menghapus menu yang sudah ada.
     */
    private function remapLegacyCategories(): void
    {
        $rows = DB::table('categories')->whereNull('deleted_at')->get();
        if ($rows->isEmpty()) {
            return;
        }

        $legacyNames = [
            'Coffee Signature', 'Black & White Based', 'Non Coffee & Tea Series', 'Mocktail',
            'Nasi Goreng Series', 'Mie Series', 'Rice Bowl', 'Menu Sharing', 'Junks Food', 'Snacks',
        ];

        $byName = $rows->keyBy('name');
        $hasLegacy = collect($legacyNames)->contains(fn ($name) => $byName->has($name));

        if (! $hasLegacy) {
            // Kategori kustom: beri station berdasarkan nama.
            foreach ($rows as $row) {
                if (in_array((string) $row->station, ['bar', 'kitchen'], true)) {
                    continue;
                }
                $name = strtolower((string) $row->name);
                $station = str_contains($name, 'minum') || str_contains($name, 'kopi') || str_contains($name, 'coffee')
                    || str_contains($name, 'tea') || str_contains($name, 'mocktail') || str_contains($name, 'dessert')
                    || str_contains($name, 'bakery') || str_contains($name, 'cake') ? 'bar' : 'kitchen';
                DB::table('categories')->where('id', $row->id)->update(['station' => $station]);
            }

            return;
        }

        $now = now();
        $targets = [
            'Minuman' => ['station' => 'bar', 'sort_order' => 1],
            'Bakery' => ['station' => 'bar', 'sort_order' => 2],
            'Additional' => ['station' => 'bar', 'sort_order' => 3],
            'Dessert' => ['station' => 'bar', 'sort_order' => 4],
            'Makanan Berat' => ['station' => 'kitchen', 'sort_order' => 5],
            'Cemilan' => ['station' => 'kitchen', 'sort_order' => 6],
        ];

        $targetIds = [];
        foreach ($targets as $name => $meta) {
            $existing = DB::table('categories')->where('name', $name)->whereNull('deleted_at')->first();
            if ($existing) {
                DB::table('categories')->where('id', $existing->id)->update([
                    'station' => $meta['station'],
                    'sort_order' => $meta['sort_order'],
                    'is_active' => true,
                    'updated_at' => $now,
                ]);
                $targetIds[$name] = $existing->id;
            } else {
                $targetIds[$name] = DB::table('categories')->insertGetId([
                    'name' => $name,
                    'station' => $meta['station'],
                    'sort_order' => $meta['sort_order'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $move = function (string $target, array $sourceNames, ?array $onlyItemNames = null) use ($byName, $targetIds, $now) {
            foreach ($sourceNames as $sourceName) {
                $source = $byName->get($sourceName);
                if (! $source) {
                    continue;
                }

                $query = DB::table('menu_items')->where('category_id', $source->id);
                if ($onlyItemNames !== null) {
                    $query->whereIn('name', $onlyItemNames);
                }

                $query->update(['category_id' => $targetIds[$target], 'updated_at' => $now]);
            }
        };

        $move('Minuman', ['Coffee Signature', 'Black & White Based', 'Non Coffee & Tea Series', 'Mocktail']);
        $move('Dessert', ['Snacks'], ['Cheese Cake Lotus', 'Cheese Cake Lemon', 'Caramel Cheese']);
        $move('Makanan Berat', ['Nasi Goreng Series', 'Mie Series', 'Rice Bowl', 'Menu Sharing']);
        $move('Cemilan', ['Junks Food', 'Snacks']);

        $keepIds = array_values($targetIds);
        DB::table('categories')
            ->whereNotIn('id', $keepIds)
            ->whereNull('deleted_at')
            ->update([
                'is_active' => false,
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);
    }
};
