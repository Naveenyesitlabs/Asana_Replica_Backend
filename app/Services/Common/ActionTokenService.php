<?php

namespace App\Services\Common;

use Illuminate\Support\Str;

final class ActionTokenService
{
    public function issue(): array
    {
        $token = Str::random(64);

        return [
            'plain' => $token,
            'hash' => $this->hash($token),
        ];
    }

    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}