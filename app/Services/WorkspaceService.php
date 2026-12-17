<?php

namespace App\Services;

use App\Models\PlanVersion;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Common\ActivityLogger;
use App\Services\Common\MediaUrl;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

final class WorkspaceService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MediaUrl $mediaUrl,
    ) {
    }

    public function listForUser(User $user): array
    {
        $this->ensureActive($user);

        return WorkspaceMember::query()
            ->where('user_id', $user->user_id)
            ->where('member_status', 'ACTIVE')
            ->with('workspace.planVersion')
            ->orderByDesc('joined_at')
            ->get()
            ->map(fn (WorkspaceMember $member): array => $this->workspaceData(
                $member->workspace,
                $member->workspace_role,
            ))
            ->all();
    }

    public function create(User $user, array $attributes): array
    {
        $this->ensureActive($user);

        $plan = PlanVersion::query()
            ->where('plan_code', 'FREE')
            ->orderByDesc('version_number')
            ->first();

        if ($plan === null) {
            throw new ServiceUnavailableHttpException(null, 'The Free plan is not configured.');
        }

        $workspaceId = (string) Str::uuid();
        $logo = $attributes['logo'] ?? null;
        $logoKey = null;

        if ($logo instanceof UploadedFile) {
            $logoKey = $logo->store('workspace-logos/'.$workspaceId, 'local');

            if (! is_string($logoKey)) {
                throw new ServiceUnavailableHttpException(null, 'The workspace logo could not be saved.');
            }
        }

        try {
            $workspace = DB::transaction(function () use ($user, $attributes, $plan, $workspaceId, $logoKey): Workspace {
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $this->ensureActive($lockedUser);
                $now = now('UTC');

                $workspace = Workspace::query()->create([
                    'workspace_id' => $workspaceId,
                    'workspace_name' => $attributes['workspace_name'],
                    'description' => $attributes['description'] ?? null,
                    'logo_storage_key' => $logoKey,
                    'created_by_user_id' => $lockedUser->user_id,
                    'plan_version_id' => $plan->plan_version_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                WorkspaceMember::query()->create([
                    'workspace_member_id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'user_id' => $lockedUser->user_id,
                    'invited_email' => $lockedUser->email_normalized,
                    'member_status' => 'ACTIVE',
                    'workspace_role' => 'WORKSPACE_OWNER',
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->activityLogger->record(
                    'WORKSPACE',
                    'WORKSPACE_CREATED',
                    'SUCCESS',
                    $lockedUser->user_id,
                    $lockedUser->user_id,
                    'WORKSPACE',
                    $workspaceId,
                    ['workspace_id' => $workspaceId, 'plan_code' => $plan->plan_code],
                );

                return $workspace;
            });
        } catch (Throwable $exception) {
            if ($logoKey !== null) {
                Storage::disk('local')->delete($logoKey);
            }

            throw $exception;
        }

        $workspace->setRelation('planVersion', $plan);

        return $this->workspaceData($workspace, 'WORKSPACE_OWNER');
    }

    private function ensureActive(User $user): void
    {
        if ($user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            throw new AuthorizationException('This account cannot access workspaces.');
        }
    }

    private function workspaceData(Workspace $workspace, string $role): array
    {
        return [
            'workspace_id' => $workspace->workspace_id,
            'workspace_name' => $workspace->workspace_name,
            'description' => $workspace->description,
            'logo_url' => $this->mediaUrl->forStorageKey($workspace->logo_storage_key),
            'workspace_role' => $role,
            'plan_code' => $workspace->planVersion->plan_code,
            'max_active_users' => $workspace->planVersion->max_active_users,
            'created_at' => $workspace->created_at?->toIso8601String(),
        ];
    }
}
