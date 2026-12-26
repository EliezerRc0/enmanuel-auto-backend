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
        DB::table('roles')->insertOrIgnore(['name' => 'collaborator', 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('dealerships', function (Blueprint $table): void {
            $table->boolean('referrals_enabled')->default(true);
        });
        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignUuid('collaborator_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('preferred_appointment_at')->nullable();
            $table->timestampTz('referral_contact_authorized_at')->nullable();
            $table->index(['collaborator_id', 'created_at']);
        });
        Schema::create('referral_bonuses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('sale_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);
            $table->timestampsTz();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('referral_bonuses');
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex(['collaborator_id', 'created_at']);
            $table->dropConstrainedForeignId('collaborator_id');
            $table->dropColumn(['preferred_appointment_at', 'referral_contact_authorized_at']);
        });
        Schema::table('dealerships', function (Blueprint $table): void {
            $table->dropColumn('referrals_enabled');
        });
        DB::table('roles')->where('name', 'collaborator')->whereNotExists(
            fn ($query) => $query->from('users')->whereColumn('users.role_id', 'roles.id')
        )->delete();
    }
};
