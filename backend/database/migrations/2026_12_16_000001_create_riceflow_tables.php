<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('timezone')->default('Asia/Manila');
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
        });
        Schema::create('business_memberships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->string('role');
            $t->unique(['business_id', 'user_id']);
        });
        DB::statement("ALTER TABLE business_memberships ADD CONSTRAINT valid_role CHECK (role IN ('owner','staff','customer'))");
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained();
            $t->string('name');
            $t->bigInteger('sack_grams');
            $t->bigInteger('price_centavos');
            $t->bigInteger('physical_grams')->default(0);
            $t->bigInteger('reserved_grams')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['business_id', 'id']);
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT valid_stock CHECK (physical_grams >= reserved_grams AND reserved_grams >= 0 AND sack_grams > 0 AND price_centavos >= 0)');
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained();
            $t->string('name');
            $t->timestamps();
            $t->unique(['business_id', 'id']);
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('business_id')->constrained();
            $t->unsignedBigInteger('product_id');
            $t->foreignId('actor_id')->constrained('users');
            $t->unsignedBigInteger('supplier_id')->nullable();
            $t->string('kind');
            $t->bigInteger('grams');
            $t->bigInteger('total_centavos');
            $t->bigInteger('unit_price_centavos')->nullable();
            $t->uuid('idempotency_key');
            $t->string('request_hash', 64);
            $t->timestamps();
            $t->foreign(['business_id', 'product_id'])->references(['business_id', 'id'])->on('products');
            $t->foreign(['business_id', 'supplier_id'])->references(['business_id', 'id'])->on('suppliers');
            $t->unique(['business_id', 'idempotency_key']);
            $t->index(['business_id', 'created_at']);
        });
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT valid_movement CHECK (total_centavos >= 0 AND ((kind = 'receipt' AND grams > 0 AND supplier_id IS NOT NULL) OR (kind = 'sale' AND grams < 0 AND unit_price_centavos IS NOT NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('business_memberships');
        Schema::dropIfExists('businesses');
    }
};
