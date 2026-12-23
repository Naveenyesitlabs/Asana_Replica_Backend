<?php

namespace App\Services\Common;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class InAppNotifier
{
    public function send(
        User $recipient,
        string $type,
        string $preference,
        array $data,
        ?string $dedupeKey = null,
    ): bool {
        if ($recipient->account_status !== 'ACTIVE'
            || $recipient->email_verified_at === null
            || ! data_get($recipient->notification_preferences, 'in_app.'.$preference, true)) {
            return false;
        }

        $now = now('UTC');
        $values = [
            'id' => $dedupeKey === null
                ? (string) Str::uuid()
                : (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'asana-replica:'.$dedupeKey),
            'type' => $type,
            'notifiable_type' => $recipient->getMorphClass(),
            'notifiable_id' => $recipient->user_id,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        return $dedupeKey === null
            ? DB::table('notifications')->insert($values)
            : DB::table('notifications')->insertOrIgnore($values) === 1;
    }
}
