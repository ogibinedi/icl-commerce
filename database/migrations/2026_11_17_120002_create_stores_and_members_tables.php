<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('status', 32)->default('active')->index();
            $table->string('origin_destination_code', 64)->nullable();
            $table->text('address_line')->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('supports_pickup')->default(false);
            $table->boolean('is_default')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('store_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['store_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_members');
        Schema::dropIfExists('stores');
    }
};
