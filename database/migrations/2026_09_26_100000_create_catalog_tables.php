<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'brands'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
                $table->string('name', 100);
                $table->timestamps();
                $table->unique(['shop_id', 'name']);
            });
        }

        // Money columns are integers in paisa (100 paisa = 1 taka); quantities allow 3 decimals for kg/litre.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('sku', 64);
            $table->string('barcode', 64)->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit', 10)->default('pcs');
            $table->bigInteger('price')->default(0);
            $table->bigInteger('cost_price')->default(0);
            $table->decimal('stock_qty', 14, 3)->default(0);
            $table->decimal('low_stock_threshold', 14, 3)->default(0);
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('active');
            $table->decimal('sold_qty', 16, 3)->default(0);
            $table->timestamp('last_sold_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['shop_id', 'sku']);
            $table->unique(['shop_id', 'barcode']);
            $table->index(['shop_id', 'title']);
            $table->index(['shop_id', 'updated_at']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('field', 16);
            $table->bigInteger('old_value');
            $table->bigInteger('new_value');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16); // opening, sale, return, restock, adjustment, damaged
            $table->decimal('qty_change', 14, 3);
            $table->decimal('stock_after', 14, 3);
            $table->string('ref_type', 16)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->string('reason', 32)->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('price_changes');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
