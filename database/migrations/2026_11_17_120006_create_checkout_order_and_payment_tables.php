<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkouts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_token_hash', 64)->nullable()->index();
            $table->string('guest_access_token_hash', 64)->nullable()->index();
            $table->string('idempotency_key', 100)->unique();
            $table->string('request_hash', 64);
            $table->unsignedBigInteger('grand_total');
            $table->json('customer_snapshot');
            $table->json('address_snapshot')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 40)->unique();
            $table->string('fulfillment_type', 32)->default('delivery');
            $table->string('status', 32)->index();
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('shipping_cost')->default(0);
            $table->unsignedBigInteger('total');
            $table->json('courier_snapshot')->nullable();
            $table->json('address_snapshot')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('sku_snapshot', 100);
            $table->string('product_name_snapshot', 200);
            $table->json('attributes_snapshot')->nullable();
            $table->unsignedBigInteger('price_snapshot');
            $table->unsignedInteger('weight_grams_snapshot');
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('subtotal');
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checkout_id')->constrained()->restrictOnDelete();
            $table->string('external_order_id', 64)->unique();
            $table->string('provider', 32);
            $table->string('method', 64)->nullable();
            $table->string('status', 32)->index();
            $table->unsignedBigInteger('gross_amount');
            $table->string('snap_token', 255)->nullable();
            $table->string('redirect_url', 512)->nullable();
            $table->string('proof_path', 512)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('external_order_id', 64);
            $table->string('transaction_id', 128);
            $table->string('transaction_status', 64);
            $table->string('fraud_status', 64)->nullable();
            $table->boolean('signature_valid');
            $table->json('raw_payload');
            $table->timestamp('processed_at');
            $table->timestamps();

            $table->unique(
                ['external_order_id', 'transaction_id', 'transaction_status'],
                'uniq_payment_event_dedup'
            );
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('courier', 64)->nullable();
            $table->string('service', 64)->nullable();
            $table->string('etd_days', 32)->nullable();
            $table->string('tracking_number', 128)->nullable()->index();
            $table->string('status', 32)->default('pending');
            $table->json('tracking_payload')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('actor_type', 32);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('delta_on_hand');
            $table->integer('delta_reserved');
            $table->string('reason', 64);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('checkouts');
    }
};
