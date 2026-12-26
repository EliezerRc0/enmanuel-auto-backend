<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A rescheduled appointment keeps blocking the slot it was moved to, so the
 * exclusion constraints have to cover the `rescheduled` status as well. Without
 * this change a rescheduled appointment would release its new slot and two
 * appointments could overlap.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_seller_no_overlap');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_seller_no_overlap EXCLUDE USING gist (seller_id WITH =, tstzrange(start_at, end_at, '[)') WITH &&) WHERE (status IN ('pending', 'confirmed', 'rescheduled'))");

        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_vehicle_no_overlap');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_vehicle_no_overlap EXCLUDE USING gist (vehicle_id WITH =, tstzrange(start_at, end_at, '[)') WITH &&) WHERE (vehicle_id IS NOT NULL AND appointment_type = 'test_drive' AND status IN ('pending', 'confirmed', 'rescheduled'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_seller_no_overlap');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_seller_no_overlap EXCLUDE USING gist (seller_id WITH =, tstzrange(start_at, end_at, '[)') WITH &&) WHERE (status IN ('pending', 'confirmed'))");

        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_vehicle_no_overlap');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_vehicle_no_overlap EXCLUDE USING gist (vehicle_id WITH =, tstzrange(start_at, end_at, '[)') WITH &&) WHERE (vehicle_id IS NOT NULL AND appointment_type = 'test_drive' AND status IN ('pending', 'confirmed'))");
    }
};
