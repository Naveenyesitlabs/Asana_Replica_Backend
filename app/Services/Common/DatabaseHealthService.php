<?php

namespace App\Services\Common;

use Illuminate\Support\Facades\DB;
use Throwable;

final class DatabaseHealthService
{
    public function isConnected(): bool
    {
        try {
            DB::connection()->select('SELECT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}