<?php

namespace App\Services\Common;

final class FrontendLinks
{
    public static function forPage(string $path, array $query): array
    {
        $suffix = $path.'?'.http_build_query($query);

        return [
            'local' => rtrim(config('account.frontend_local_url'), '/').$suffix,
            'deployed' => rtrim(config('account.frontend_deployed_url'), '/').$suffix,
        ];
    }
}
