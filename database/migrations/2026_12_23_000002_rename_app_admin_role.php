<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $dropCheck = $this->dropCheckSyntax();
        DB::statement("ALTER TABLE users {$dropCheck} users_role_check, ADD CONSTRAINT users_role_transition_check CHECK (user_role IN ('APP_ADMIN', 'Administrator', 'STANDARD_USER'))");
        DB::table('users')->where('user_role', 'APP_ADMIN')->update(['user_role' => 'Administrator']);
        DB::statement("ALTER TABLE users {$dropCheck} users_role_transition_check, ADD CONSTRAINT users_role_check CHECK (user_role IN ('Administrator', 'STANDARD_USER'))");
    }

    public function down(): void
    {
        $dropCheck = $this->dropCheckSyntax();
        DB::statement("ALTER TABLE users {$dropCheck} users_role_check, ADD CONSTRAINT users_role_transition_check CHECK (user_role IN ('APP_ADMIN', 'Administrator', 'STANDARD_USER'))");
        DB::table('users')->where('user_role', 'Administrator')->update(['user_role' => 'APP_ADMIN']);
        DB::statement("ALTER TABLE users {$dropCheck} users_role_transition_check, ADD CONSTRAINT users_role_check CHECK (user_role IN ('APP_ADMIN', 'STANDARD_USER'))");
    }

    private function dropCheckSyntax(): string
    {
        $version = DB::selectOne('SELECT VERSION() AS version')->version;

        return str_contains(strtolower($version), 'mariadb') ? 'DROP CONSTRAINT' : 'DROP CHECK';
    }
};
