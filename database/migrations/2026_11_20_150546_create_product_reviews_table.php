<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('comment');
            $table->string('variant_label', 160)->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'user_id'], 'product_reviews_product_user_unique');
            $table->index(['product_id', 'is_visible', 'created_at'], 'product_reviews_product_visible_created_idx');
            $table->index(['product_id', 'is_visible', 'rating'], 'product_reviews_product_visible_rating_idx');
        });

        DB::statement('ALTER TABLE product_reviews ADD CONSTRAINT chk_product_reviews_rating CHECK (rating >= 1 AND rating <= 5)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
    }
};
