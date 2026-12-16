<?php

namespace App\Services\Common;

final class MediaUrl
{
    public function forStorageKey(?string $storageKey): ?string
    {
        if (! is_string($storageKey) || $storageKey === '') {
            return null;
        }

        return route('api.v1.media.show', ['key' => $storageKey]);
    }
}
