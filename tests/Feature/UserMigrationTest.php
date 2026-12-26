<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserMigrationTest extends TestCase
{
    public function test_legacy_users_and_sessions_are_preserved_when_identifiers_change(): void
    {
        config(['database.connections.legacy_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('legacy_test');

        try {
            (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
            (require database_path('migrations/2026_12_05_011711_create_personal_access_tokens_table.php'))->up();
            (require database_path('migrations/2026_12_05_012547_create_roles_and_dealerships_tables.php'))->up();
            DB::table('users')->insert(['id' => 42, 'name' => 'Ana Perez', 'email' => 'ana@example.test', 'password' => 'original-hash']);
            DB::table('sessions')->insert(['id' => 'session', 'user_id' => 42, 'payload' => 'original-payload', 'last_activity' => 1]);
            DB::table('password_reset_tokens')->insert(['email' => 'ana@example.test', 'token' => 'reset-hash']);
            DB::table('personal_access_tokens')->insert([
                'tokenable_type' => 'App\\Models\\User', 'tokenable_id' => 42,
                'name' => 'test', 'token' => str_repeat('a', 64),
            ]);
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame('42', (string) DB::table('personal_access_tokens')->where('name', 'test')->value('tokenable_id'));

            (require database_path('migrations/2026_12_05_013032_migrate_legacy_users_to_uuid.php'))->up();

            $user = DB::table('users')->where('legacy_id', 42)->first();
            $session = DB::table('sessions')->where('id', 'session')->first();
            $this->assertTrue(Str::isUuid($user->id));
            $this->assertSame('Ana Perez', $user->first_name);
            $this->assertSame('original-hash', $user->password);
            $this->assertFalse((bool) $user->is_active);
            $this->assertSame($user->id, $session->user_id);
            $this->assertSame('original-payload', $session->payload);
            $this->assertSame('reset-hash', DB::table('password_reset_tokens')->where('email', $user->email)->value('token'));
            $this->assertSame($user->id, DB::table('personal_access_tokens')->where('name', 'test')->value('tokenable_id'));
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('legacy_test');
        }
    }

    public function test_migration_rolls_back_if_a_session_has_an_unknown_user(): void
    {
        config(['database.connections.legacy_failure' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('legacy_failure');

        try {
            (require database_path('migrations/0001_01_01_000000_create_users_table.php'))->up();
            (require database_path('migrations/2026_12_05_011711_create_personal_access_tokens_table.php'))->up();
            (require database_path('migrations/2026_12_05_012547_create_roles_and_dealerships_tables.php'))->up();
            DB::table('sessions')->insert(['id' => 'orphan', 'user_id' => 999, 'payload' => 'original', 'last_activity' => 1]);

            try {
                (require database_path('migrations/2026_12_05_013032_migrate_legacy_users_to_uuid.php'))->up();
                $this->fail('Expected the migration to reject an unknown user.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('unknown legacy user', $exception->getMessage());
            }

            $this->assertTrue(Schema::hasColumn('users', 'name'));
            $this->assertFalse(Schema::hasTable('legacy_users'));
            $this->assertSame('original', DB::table('sessions')->where('id', 'orphan')->value('payload'));
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('legacy_failure');
        }
    }
}
