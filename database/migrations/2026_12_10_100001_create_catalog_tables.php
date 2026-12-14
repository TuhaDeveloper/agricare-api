<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('name_bn', 150);
            $table->text('description_bn')->nullable();
            $table->string('image_url', 255);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('slug', 150)->unique();
            $table->string('sku', 80)->unique();
            $table->string('brand', 120);
            $table->string('name_bn', 200);
            $table->text('short_description_bn');
            $table->text('usage_instructions_bn')->nullable();
            $table->json('details_json')->nullable();
            $table->json('crop_types_json')->nullable();
            $table->json('care_tags_json')->nullable();
            $table->unsignedInteger('price_bdt');
            $table->unsignedInteger('original_price_bdt')->nullable();
            $table->unsignedInteger('stock_count')->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(5);
            $table->boolean('is_perishable')->default(false);
            $table->string('unit_label', 80);
            $table->decimal('rating_avg', 3, 2)->default(4.80);
            $table->unsignedInteger('review_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category_id', 'is_active', 'price_bdt']);
            $table->index(['is_active', 'review_count']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('url', 255);
            $table->string('alt_bn', 200);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku', 80)->unique();
            $table->enum('attribute_type', ['size', 'weight', 'volume_liter', 'pack', 'combo'])->default('size');
            $table->string('label_bn', 80);
            $table->decimal('unit_value', 10, 2)->nullable();
            $table->string('unit_code', 20)->nullable();
            $table->unsignedInteger('price_bdt');
            $table->unsignedInteger('original_price_bdt')->nullable();
            $table->unsignedInteger('stock_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['product_id', 'is_active']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->enum('type', ['sale', 'restock', 'return_restock', 'exchange_out', 'damage', 'adjustment']);
            $table->integer('quantity_delta');
            $table->string('batch_code', 60)->nullable();
            $table->date('expiry_date')->nullable();
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['product_id', 'created_at']);
            $table->index(['expiry_date']);
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('reviewer_name', 120);
            $table->unsignedTinyInteger('rating');
            $table->text('comment_bn');
            $table->boolean('is_verified_purchase')->default(false);
            $table->enum('status', ['pending', 'approved', 'hidden'])->default('pending');
            $table->timestamps();

            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
