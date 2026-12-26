<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (Schema::getTables() as $table) {
                foreach (Schema::getForeignKeys($table['name']) as $foreignKey) {
                    if ($foreignKey['foreign_table'] === 'users') {
                        throw new RuntimeException('Additional references to users require a specific migration.');
                    }
                }
            }

            DB::table('roles')->insertOrIgnore(['name' => 'seller', 'created_at' => now(), 'updated_at' => now()]);
            $roleId = DB::table('roles')->where('name', 'seller')->value('id');

            Schema::rename('users', 'legacy_users');
            Schema::rename('sessions', 'legacy_sessions');

            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER INDEX users_pkey RENAME TO legacy_users_pkey');
                DB::statement('ALTER INDEX sessions_pkey RENAME TO legacy_sessions_pkey');
            }

            Schema::create('users', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('legacy_id')->nullable()->unique('users_legacy_id_unique');
                $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
                $table->foreignUuid('dealership_id')->nullable()->constrained()->restrictOnDelete();
                $table->string('first_name');
                $table->string('last_name');
                $table->string('email')->unique('users_uuid_email_unique');
                $table->string('password');
                $table->string('phone')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('email_verified_at')->nullable();
                $table->rememberToken();
                $table->timestamps();
                $table->softDeletes();
            });

            Schema::create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->uuid('user_id')->nullable()->index('sessions_uuid_user_id_index');
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index('sessions_uuid_last_activity_index');
            });

            foreach (DB::table('legacy_users')->orderBy('id')->cursor() as $user) {
                DB::table('users')->insert([
                    'id' => (string) Str::uuid(), 'legacy_id' => $user->id, 'role_id' => $roleId,
                    'first_name' => $user->name, 'last_name' => '', 'email' => $user->email,
                    'password' => $user->password, 'email_verified_at' => $user->email_verified_at,
                    'remember_token' => $user->remember_token, 'is_active' => false,
                    'created_at' => $user->created_at, 'updated_at' => $user->updated_at,
                ]);
            }

            foreach (DB::table('legacy_sessions')->orderBy('id')->cursor() as $session) {
                $userId = $session->user_id === null ? null : DB::table('users')->where('legacy_id', $session->user_id)->value('id');
                if ($session->user_id !== null && $userId === null) {
                    throw new RuntimeException('A session refers to an unknown legacy user.');
                }
                DB::table('sessions')->insert([
                    'id' => $session->id, 'user_id' => $userId, 'ip_address' => $session->ip_address,
                    'user_agent' => $session->user_agent, 'payload' => $session->payload,
                    'last_activity' => $session->last_activity,
                ]);
            }

            DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\User')
                ->orderBy('id')->chunkById(500, function ($tokens): void {
                    foreach ($tokens as $token) {
                        $userId = ctype_digit((string) $token->tokenable_id)
                            ? DB::table('users')->where('legacy_id', $token->tokenable_id)->value('id')
                            : null;
                        if ($userId === null) {
                            throw new RuntimeException('A token refers to an unknown legacy user.');
                        }
                        DB::table('personal_access_tokens')->where('id', $token->id)->update(['tokenable_id' => $userId]);
                    }
                });

            Schema::drop('legacy_sessions');
            Schema::drop('legacy_users');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('User UUID migration cannot be safely reversed automatically.');
    }
};
