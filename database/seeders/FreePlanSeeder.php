<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FreePlanSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('plan_versions')->where('plan_code', 'FREE')->exists()) {
            return;
        }

        $now = now('UTC');

        DB::table('plan_versions')->insert([
            'plan_version_id' => (string) Str::uuid(),
            'plan_code' => 'FREE',
            'version_number' => 1,
            'max_active_users' => 5,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
