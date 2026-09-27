<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Enquiries and demo requests from the public landing page (not tenant data).
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16)->default('enquiry'); // enquiry | demo
            $table->string('name', 120);
            $table->string('shop_name', 120)->nullable();
            $table->string('mobile', 20);
            $table->string('email')->nullable();
            $table->string('business_type', 32)->nullable(); // grocery | cosmetics | general | other
            $table->string('city', 80)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 16)->default('new'); // new | contacted | converted | closed
            $table->text('admin_note')->nullable();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        // The shared public demo shop: protected account settings, reset nightly.
        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn('is_demo'));
        Schema::dropIfExists('leads');
    }
};
