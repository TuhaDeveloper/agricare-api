<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->enum('type', ['percent', 'fixed'])->default('percent');
            $table->unsignedInteger('value');
            $table->unsignedInteger('min_order_bdt')->default(0);
            $table->unsignedInteger('max_discount_bdt')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name_bn', 150);
            $table->unsignedInteger('base_fee_bdt');
            $table->unsignedInteger('free_shipping_min_bdt')->nullable();
            $table->string('estimated_days_text', 100);
            $table->boolean('is_cod_supported')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_method_id')->constrained('shipping_methods')->cascadeOnDelete();
            $table->string('district_name_bn', 80);
            $table->string('area_name_bn', 120)->nullable();
            $table->unsignedInteger('extra_fee_bdt')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['district_name_bn', 'is_active']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('shipping_method_id')->nullable()->constrained('shipping_methods')->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('phone', 20)->index();
            $table->string('city', 80);
            $table->string('area', 120);
            $table->text('address');
            $table->string('note', 255)->nullable();
            $table->string('coupon_code', 50)->nullable();
            $table->unsignedInteger('subtotal_bdt');
            $table->unsignedInteger('delivery_fee_bdt');
            $table->unsignedInteger('discount_bdt')->default(0);
            $table->unsignedInteger('total_bdt');
            $table->enum('payment_method', ['cod'])->default('cod');
            $table->enum('status', ['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled', 'returned'])->default('pending');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('variant_label', 80)->nullable();
            $table->string('product_name_snapshot', 200);
            $table->unsignedInteger('unit_price_bdt');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('line_total_bdt');
            $table->timestamps();
        });

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('note', 255)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('shipping_method_id')->nullable()->constrained('shipping_methods')->nullOnDelete();
            $table->string('courier_name', 100)->nullable();
            $table->string('tracking_number', 100)->nullable()->index();
            $table->enum('delivery_status', [
                'pending',
                'packed',
                'handed_to_courier',
                'in_transit',
                'out_for_delivery',
                'delivered',
                'failed_attempt',
                'returned',
            ])->default('pending');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 40)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->enum('type', ['return', 'exchange'])->default('return');
            $table->string('reason', 200);
            $table->text('customer_note')->nullable();
            $table->json('photo_urls_json')->nullable();
            $table->enum('status', ['requested', 'approved', 'pickup_scheduled', 'received', 'refunded', 'exchanged', 'rejected'])->default('requested');
            $table->unsignedInteger('refund_amount_bdt')->default(0);
            $table->foreignId('replacement_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained('order_returns')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->enum('condition', ['unopened', 'damaged', 'wrong_item'])->default('damaged');
            $table->boolean('restock_approved')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('shipping_methods');
        Schema::dropIfExists('coupons');
    }
};
