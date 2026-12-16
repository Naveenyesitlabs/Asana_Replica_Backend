<?php

namespace App\Services\Common;

use App\Models\ActivityLog;
use Illuminate\Support\Str;

final class ActivityLogger
{
    public function record(
        string $module,
        string $action,
        string $result,
        ?string $affectedUserId = null,
        ?string $actorUserId = null,
        ?string $recordType = null,
        ?string $recordId = null,
        array $safeDetails = [],
    ): void {
        $now = now('UTC');

        ActivityLog::query()->create([
            'log_id' => (string) Str::uuid(),
            'user_id' => $affectedUserId,
            'performed_by_user_id' => $actorUserId,
            'module_name' => $module,
            'action_code' => $action,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'result' => $result,
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'safe_details' => $this->removeSecrets($safeDetails),
        ]);
    }

    private function removeSecrets(array $details): array
    {
        $safe = [];

        foreach ($details as $key => $value) {
            if (preg_match('/password|token|secret|credential/i', (string) $key)) {
                continue;
            }

            if (is_array($value)) {
                $safe[$key] = $this->removeSecrets($value);
            } elseif (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }
}