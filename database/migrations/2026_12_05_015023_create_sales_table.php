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
        Schema::create('sales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vehicle_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('seller_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('lead_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('final_sale_price', 12, 2);
            $table->decimal('front_end_gross', 12, 2)->nullable();
            $table->decimal('back_end_gross', 12, 2)->nullable();
            $table->decimal('commission_amount', 12, 2)->nullable();
            $table->decimal('bonus_amount', 12, 2)->nullable();
            $table->string('payment_type');
            $table->string('commission_status')->default('pending');
            $table->timestampTz('sold_at');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->foreign(['vehicle_id', 'seller_id'])->references(['id', 'seller_id'])->on('vehicles')->restrictOnDelete();
            $table->foreign(['lead_id', 'customer_id', 'seller_id'])->references(['id', 'customer_id', 'seller_id'])->on('leads')->restrictOnDelete();
            $table->index(['seller_id', 'sold_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_price_check CHECK (final_sale_price >= 0)');
            DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_payment_check CHECK (payment_type IN ('cash', 'finance', 'lease'))");
            DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_commission_status_check CHECK (commission_status IN ('pending', 'approved', 'paid', 'cancelled'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
