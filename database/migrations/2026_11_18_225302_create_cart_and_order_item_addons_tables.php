<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table): void {
            $table->string('configuration_hash', 64)->default('')->after('variant_id');
            // Create the new composite unique starting with cart_id BEFORE dropping the old one
            // so InnoDB foreign key on cart_id always keeps a valid backing index.
            $table->unique(['cart_id', 'variant_id', 'configuration_hash'], 'uniq_cart_items_variant_config');
            $table->dropUnique('cart_items_cart_id_variant_id_unique');
        });

        Schema::create('cart_item_addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_item_id')->constrained('cart_items')->cascadeOnDelete();
            $table->foreignId('addon_option_id')->constrained('product_addon_options')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['cart_item_id', 'addon_option_id'], 'uniq_cart_item_addon_option');
        });

        Schema::create('order_item_addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('addon_option_id')->nullable()->constrained('product_addon_options')->nullOnDelete();
            $table->foreignId('linked_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('group_name_snapshot', 120);
            $table->string('label_snapshot', 180);
            $table->string('condition_label_snapshot', 60)->nullable();
            $table->string('sku_snapshot', 100)->nullable();
            $table->unsignedBigInteger('price_snapshot');
            $table->unsignedInteger('weight_grams_snapshot')->default(0);
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['status', 'expires_at'], 'idx_orders_status_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('idx_orders_status_expires_at');
        });

        Schema::dropIfExists('order_item_addons');
        Schema::dropIfExists('cart_item_addons');

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->unique(['cart_id', 'variant_id'], 'cart_items_cart_id_variant_id_unique');
            $table->dropUnique('uniq_cart_items_variant_config');
            $table->dropColumn('configuration_hash');
        });
    }
};
