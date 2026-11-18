<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per verified Envato sale. The purchase code itself is never
        // stored: only its SHA-256 (for lookups) and the last 4 characters.
        Schema::create('licenses', function (Blueprint $table) {
            $table->id();
            $table->char('code_hash', 64)->unique();
            $table->string('code_hint', 4);
            $table->string('buyer', 100)->nullable();
            $table->string('license_type', 60)->nullable();
            $table->unsignedBigInteger('item_id');
            $table->dateTime('sold_at')->nullable();
            $table->dateTime('supported_until')->nullable();
            $table->dateTime('verified_at');
            $table->dateTime('revoked_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        // Where a license is used. At most one active non-local activation per license.
        Schema::create('activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 253);
            $table->boolean('is_local')->default(false);
            $table->char('install_id', 36)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->string('app_version', 20)->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->dateTime('deactivated_at')->nullable();
            $table->timestamps();
            $table->index(['license_id', 'domain']);
        });

        Schema::create('releases', function (Blueprint $table) {
            $table->id();
            $table->string('version', 20)->unique();
            $table->string('path', 255);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->text('signature');
            $table->text('changelog')->nullable();
            $table->string('min_php', 10)->default('8.2');
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('releases');
        Schema::dropIfExists('activations');
        Schema::dropIfExists('licenses');
    }
};
