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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        }

        Schema::table('leads', function (Blueprint $table): void {
            $table->unique(['id', 'customer_id', 'seller_id']);
        });

        Schema::create('seller_availability', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('seller_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('slot_duration_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['seller_id', 'day_of_week', 'is_active']);
        });

        Schema::create('seller_availability_exceptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('seller_id')->constrained()->restrictOnDelete();
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['seller_id', 'start_at', 'end_at']);
        });

        Schema::create('appointments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('seller_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('lead_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('dealership_id')->constrained()->restrictOnDelete();
            $table->string('appointment_type');
            $table->timestampTz('start_at');
            $table->timestampTz('end_at');
            $table->string('status')->default('pending');
            $table->text('customer_notes')->nullable();
            $table->text('seller_notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('external_calendar_event_id')->nullable();
            $table->timestamps();
            $table->foreign(['seller_id', 'dealership_id'])->references(['id', 'dealership_id'])->on('sellers')->restrictOnDelete();
            $table->foreign(['vehicle_id', 'seller_id'])->references(['id', 'seller_id'])->on('vehicles')->restrictOnDelete();
            $table->foreign(['lead_id', 'customer_id', 'seller_id'])->references(['id', 'customer_id', 'seller_id'])->on('leads')->restrictOnDelete();
            $table->index(['seller_id', 'start_at']);
            $table->index(['customer_id', 'start_at']);
        });

        Schema::create('appointment_status_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('appointment_id')->constrained()->restrictOnDelete();
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->foreignUuid('changed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['appointment_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE seller_availability ADD CONSTRAINT availability_values_check CHECK (day_of_week BETWEEN 1 AND 7 AND start_time < end_time AND slot_duration_minutes > 0)');
            DB::statement("ALTER TABLE seller_availability ADD CONSTRAINT availability_no_overlap EXCLUDE USING gist (seller_id WITH =, day_of_week WITH =, int4range((extract(epoch from start_time))::integer, (extract(epoch from end_time))::integer, '[)') WITH &&) WHERE (is_active)");
            DB::statement('ALTER TABLE seller_availability_exceptions ADD CONSTRAINT availability_exceptions_time_check CHECK (start_at < end_at)');
            DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_time_check CHECK (start_at < end_at)');
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_type_check CHECK (appointment_type IN ('test_drive', 'vehicle_viewing', 'financing_consultation', 'general_consultation'))");
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_status_check CHECK (status IN ('pending', 'confirmed', 'completed', 'cancelled', 'no_show', 'rescheduled'))");
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_seller_no_overlap EXCLUDE USING gist (seller_id WITH =, tstzrange(start_at, end_at, '[)') WITH &&) WHERE (status IN ('pending', 'confirmed'))");
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_vehicle_no_overlap EXCLUDE USING gist (vehicle_id WITH =, tstzrange(start_at, end_at, '[)') WITH &&) WHERE (vehicle_id IS NOT NULL AND appointment_type = 'test_drive' AND status IN ('pending', 'confirmed'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointment_status_history');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('seller_availability_exceptions');
        Schema::dropIfExists('seller_availability');
        Schema::table('leads', fn (Blueprint $table) => $table->dropUnique(['id', 'customer_id', 'seller_id']));
    }
};
