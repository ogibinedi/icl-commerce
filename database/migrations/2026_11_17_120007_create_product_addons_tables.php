<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_addon_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_required')->default(false);
            $table->string('selection_mode', 20)->default('single');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_addon_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('addon_group_id')->constrained('product_addon_groups')->cascadeOnDelete();
            $table->foreignId('linked_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('label', 150);
            $table->string('condition_label', 40)->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedInteger('weight_grams')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_addon_options');
        Schema::dropIfExists('product_addon_groups');
    }
};
