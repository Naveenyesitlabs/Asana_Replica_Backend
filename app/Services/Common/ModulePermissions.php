<?php

namespace App\Services\Common;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ModulePermissions
{
    public const MODULES = ['WORKSPACE', 'TEAM', 'PROJECT', 'TASK', 'NOTIFICATION', 'BILLING'];

    public function forUser(User $user): array
    {
        $saved = DB::table('user_module_permissions')
            ->where('user_id', $user->user_id)
            ->get()
            ->keyBy('module_code');
        $defaultAllowed = $user->user_role === 'Administrator' || $saved->isEmpty();

        return collect(self::MODULES)->mapWithKeys(static function (string $module) use ($saved, $defaultAllowed): array {
            $permission = $saved->get($module);

            return [$module => [
                'read' => $defaultAllowed || (bool) ($permission?->can_read),
                'write' => $defaultAllowed || (bool) ($permission?->can_write),
            ]];
        })->all();
    }

    public function allows(User $user, string $module, string $action): bool
    {
        return $this->forUser($user)[$module][$action] ?? false;
    }

    public function set(User $admin, User $user, string $module, bool $read, bool $write): array
    {
        DB::transaction(function () use ($admin, $user, $module, $read, $write): void {
            $now = now();
            foreach (self::MODULES as $code) {
                DB::table('user_module_permissions')->insertOrIgnore([
                    'user_id' => $user->user_id,
                    'module_code' => $code,
                    'can_read' => false,
                    'can_write' => false,
                    'granted_by_user_id' => $admin->user_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('user_module_permissions')
                ->where('user_id', $user->user_id)
                ->where('module_code', $module)
                ->update([
                    'can_read' => $read,
                    'can_write' => $write,
                    'granted_by_user_id' => $admin->user_id,
                    'updated_at' => $now,
                ]);
        });

        return $this->forUser($user);
    }
}
