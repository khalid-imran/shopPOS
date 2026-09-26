<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_no', 32);
            $table->uuid('client_uuid');
            $table->string('device_id', 64)->nullable();
            $table->string('temp_invoice_no', 48)->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_mobile', 20)->nullable();
            $table->bigInteger('subtotal');
            $table->string('discount_type', 8)->nullable();
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->bigInteger('discount')->default(0);
            $table->bigInteger('tax')->default(0);
            $table->bigInteger('total');
            $table->bigInteger('tendered')->default(0);
            $table->bigInteger('change')->default(0);
            $table->bigInteger('cost_total')->default(0);
            $table->bigInteger('refunded_total')->default(0);
            $table->string('status', 20)->default('completed'); // completed, partially_returned, returned
            $table->boolean('synced_offline')->default(false);
            $table->timestamp('sold_at');
            $table->date('business_date');
            $table->timestamps();

            $table->unique(['shop_id', 'invoice_no']);
            $table->unique(['shop_id', 'client_uuid']);
            $table->index(['shop_id', 'business_date']);
            $table->index(['shop_id', 'customer_mobile']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title_snapshot');
            $table->string('unit', 10)->default('pcs');
            $table->decimal('qty', 14, 3);
            $table->bigInteger('unit_price');
            $table->bigInteger('cost_price')->default(0);
            $table->string('discount_type', 8)->nullable();
            $table->decimal('discount_value', 12, 2)->default(0);
            $table->bigInteger('discount')->default(0);      // line discount
            $table->bigInteger('line_total');                // qty x unit_price minus line discount
            $table->bigInteger('cart_discount_share')->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->bigInteger('tax')->default(0);
            $table->bigInteger('net_total');                 // amount the customer actually paid for this line
            $table->decimal('returned_qty', 14, 3)->default(0);
            $table->bigInteger('refunded_amount')->default(0);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'product_id']);
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('return_no', 32);
            $table->uuid('client_uuid')->nullable();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('refund_total');
            $table->bigInteger('cost_total')->default(0);
            $table->string('refund_method', 16); // cash, original, exchange
            $table->foreignId('exchange_sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('returned_at');
            $table->date('business_date');
            $table->timestamps();

            $table->unique(['shop_id', 'return_no']);
            $table->unique(['shop_id', 'client_uuid']);
            $table->index(['shop_id', 'business_date']);
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('qty', 14, 3);
            $table->string('reason', 24);
            $table->string('reason_note')->nullable();
            $table->boolean('resellable');
            $table->bigInteger('amount');
            $table->bigInteger('cost')->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('return_id')->nullable()->constrained('returns')->cascadeOnDelete();
            $table->string('method', 16); // cash, card, bkash, nagad, rocket, exchange
            $table->bigInteger('amount');
            $table->string('txn_ref', 64)->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'method']);
        });

        Schema::create('daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->bigInteger('gross_sales')->default(0);
            $table->bigInteger('returns_total')->default(0);
            $table->unsignedInteger('returns_count')->default(0);
            $table->bigInteger('net_sales')->default(0);
            $table->bigInteger('cost')->default(0);
            $table->unsignedInteger('invoice_count')->default(0);
            $table->timestamps();
            $table->unique(['shop_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_summaries');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
