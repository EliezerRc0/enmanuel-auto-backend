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
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->unique(['id', 'seller_id']);
        });

        Schema::create('leads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('seller_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source');
            $table->string('status')->default('new');
            $table->text('message')->nullable();
            $table->decimal('estimated_budget', 12, 2)->nullable();
            $table->boolean('financing_interested')->default(false);
            $table->boolean('has_trade_in')->default(false);
            $table->text('notes')->nullable();
            $table->timestampTz('last_contact_at')->nullable();
            $table->timestampTz('next_follow_up_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign(['vehicle_id', 'seller_id'])->references(['id', 'seller_id'])->on('vehicles')->restrictOnDelete();
            $table->index(['seller_id', 'status']);
            $table->index(['seller_id', 'next_follow_up_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE leads ADD CONSTRAINT leads_status_check CHECK (status IN ('new', 'contacted', 'qualified', 'appointment_scheduled', 'negotiation', 'won', 'lost'))");
            DB::statement("ALTER TABLE leads ADD CONSTRAINT leads_source_check CHECK (source IN ('website', 'instagram', 'facebook', 'tiktok', 'whatsapp', 'referral', 'qr_code', 'other'))");
            DB::statement('ALTER TABLE leads ADD CONSTRAINT leads_budget_check CHECK (estimated_budget IS NULL OR estimated_budget >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leads');
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropUnique(['id', 'seller_id']));
    }
};
