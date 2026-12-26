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
        Schema::table('sellers', function (Blueprint $table): void {
            $table->unique(['id', 'dealership_id']);
        });
        Schema::table('vehicle_trims', function (Blueprint $table): void {
            $table->unique(['id', 'vehicle_model_id']);
        });

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('seller_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('dealership_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_model_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_trim_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('vin', 17)->unique();
            $table->string('stock_number');
            $table->smallInteger('year');
            $table->decimal('price', 12, 2);
            $table->decimal('msrp', 12, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('mileage');
            $table->string('condition');
            $table->string('body_type');
            $table->string('exterior_color');
            $table->string('interior_color')->nullable();
            $table->string('transmission');
            $table->string('fuel_type');
            $table->string('drivetrain');
            $table->string('engine')->nullable();
            $table->unsignedSmallInteger('doors')->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('draft');
            $table->string('slug')->unique();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_published')->default(false);
            $table->timestampTz('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['dealership_id', 'stock_number']);
            $table->foreign(['seller_id', 'dealership_id'])->references(['id', 'dealership_id'])->on('sellers')->restrictOnDelete();
            $table->foreign(['vehicle_trim_id', 'vehicle_model_id'])->references(['id', 'vehicle_model_id'])->on('vehicle_trims')->restrictOnDelete();
            $table->index(['is_published', 'status', 'created_at']);
            $table->index(['vehicle_model_id', 'year']);
            $table->index('price');
        });

        Schema::create('vehicle_images', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vehicle_id')->constrained()->restrictOnDelete();
            $table->string('image_url');
            $table->string('storage_key')->unique();
            $table->string('alt_text')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['vehicle_id', 'display_order']);
        });

        Schema::create('vehicle_feature_mappings', function (Blueprint $table): void {
            $table->foreignUuid('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_feature_id')->constrained()->cascadeOnDelete();
            $table->primary(['vehicle_id', 'vehicle_feature_id']);
            $table->index('vehicle_feature_id');
        });

        Schema::create('vehicle_price_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('vehicle_id')->constrained()->restrictOnDelete();
            $table->decimal('previous_price', 12, 2);
            $table->decimal('new_price', 12, 2);
            $table->foreignUuid('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['vehicle_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_values_check CHECK (price >= 0 AND (msrp IS NULL OR msrp >= 0) AND mileage >= 0 AND year > 0 AND vin ~ '^[A-HJ-NPR-Z0-9]{17}$')");
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_status_check CHECK (status IN ('draft', 'available', 'reserved', 'sold', 'unavailable'))");
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_condition_check CHECK (condition IN ('new', 'used', 'certified_pre_owned'))");
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_body_type_check CHECK (body_type IN ('sedan', 'suv', 'truck', 'coupe', 'convertible', 'hatchback', 'wagon', 'minivan', 'van'))");
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_fuel_type_check CHECK (fuel_type IN ('gasoline', 'diesel', 'hybrid', 'plug_in_hybrid', 'electric'))");
            DB::statement("ALTER TABLE vehicles ADD CONSTRAINT vehicles_drivetrain_check CHECK (drivetrain IN ('fwd', 'rwd', 'awd', '4wd'))");
            DB::statement('ALTER TABLE vehicle_price_history ADD CONSTRAINT vehicle_price_history_values_check CHECK (previous_price >= 0 AND new_price >= 0)');
            DB::statement('CREATE UNIQUE INDEX vehicle_images_one_primary ON vehicle_images (vehicle_id) WHERE is_primary');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX vehicle_images_one_primary ON vehicle_images (vehicle_id) WHERE is_primary = 1');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicle_price_history');
        Schema::dropIfExists('vehicle_feature_mappings');
        Schema::dropIfExists('vehicle_images');
        Schema::dropIfExists('vehicles');
        Schema::table('vehicle_trims', fn (Blueprint $table) => $table->dropUnique(['id', 'vehicle_model_id']));
        Schema::table('sellers', fn (Blueprint $table) => $table->dropUnique(['id', 'dealership_id']));
    }
};
