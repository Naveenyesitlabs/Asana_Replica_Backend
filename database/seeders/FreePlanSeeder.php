<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FreePlanSeeder extends Seeder
{
    public function run(): void
    {
        $now = now('UTC');

        if (DB::table('plan_versions')->where('plan_code', 'FREE')->exists()) {
            DB::table('plan_versions')
                ->where('plan_code', 'FREE')
                ->where('max_active_users', '!=', 2)
                ->update(['max_active_users' => 2, 'updated_at' => $now]);

            return;
        }

        DB::table('plan_versions')->insert([
            'plan_version_id' => (string) Str::uuid(),
            'plan_code' => 'FREE',
            'version_number' => 1,
            'max_active_users' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
