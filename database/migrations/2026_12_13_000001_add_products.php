<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One license server for every product the author sells: licenses and
 * releases belong to a product. A product without an Envato item id is in
 * pre-launch (not on sale yet): codes are not checked, installs stay
 * "unverified" until the item id is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();   // sent by installs, e.g. rankpilot-ai
            $table->string('name', 100);
            $table->unsignedBigInteger('envato_item_id')->nullable()->unique(); // null = pre-launch
            $table->text('public_key')->nullable();  // PEM; null = the default key file
            $table->timestamps();
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        Schema::table('releases', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->dropUnique(['version']);
            $table->unique(['product_id', 'version']);
        });

        // Rows from before products existed are RankPilot AI's (set its item id
        // afterwards with: php artisan product:save rankpilot-ai "RankPilot AI" --item=…).
        if (DB::table('licenses')->exists() || DB::table('releases')->exists()) {
            $id = DB::table('products')->insertGetId([
                'slug' => 'rankpilot-ai',
                'name' => 'RankPilot AI',
                'envato_item_id' => DB::table('licenses')->max('item_id') ?: null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('licenses')->update(['product_id' => $id]);
            DB::table('releases')->update(['product_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            // MySQL: the foreign key uses the unique index, so drop it first.
            $table->dropForeign(['product_id']);
            $table->dropUnique(['product_id', 'version']);
            $table->dropColumn('product_id');
            $table->unique('version');
        });
        Schema::table('licenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
        Schema::dropIfExists('products');
    }
};
