<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('currency', 8)->default('BDT');
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->string('timezone', 64)->default('Asia/Dhaka');
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('invoice_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('paper_size', 8)->default('80mm');
            $table->string('prefix', 16)->default('INV-');
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedBigInteger('next_return_number')->default(1);
            $table->boolean('show_logo')->default(true);
            $table->boolean('show_address')->default(true);
            $table->boolean('show_phone')->default(true);
            $table->boolean('show_tax')->default(true);
            $table->boolean('show_qr')->default(true);
            $table->string('header_text', 500)->nullable();
            $table->string('footer_text', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
        Schema::dropIfExists('invoice_settings');
        Schema::dropIfExists('shops');
    }
};
