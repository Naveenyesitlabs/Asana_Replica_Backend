<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSession;
use App\Models\WorkspaceMember;
use App\Notifications\ResetPasswordEmail;
use App\Notifications\VerifyAccountEmail;
use App\Notifications\VerifyEmailChangeEmail;
use App\Services\Common\ActionTokenService;
use App\Services\Common\ActivityLogger;
use App\Services\Common\MediaUrl;
use App\Services\Common\ModulePermissions;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

final class AuthService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly ActionTokenService $actionTokens,
        private readonly MediaUrl $mediaUrl,
        private readonly WorkspaceService $workspaces,
        private readonly ModulePermissions $modulePermissions,
    ) {
    }

    public function register(array $attributes): User
    {
        if (config('mail.default') !== 'smtp') {
            throw new ServiceUnavailableHttpException(
                null,
                'Configure SMTP in the local .env file before registering accounts.',
            );
        }

        try {
            return DB::transaction(function () use ($attributes): User {
                $now = now('UTC');
                $email = trim($attributes['email']);
                $userId = (string) Str::uuid();
                $token = $this->actionTokens->issue();
                $expiresAt = $now->copy()->addMinutes(config('account.action_token_ttl_minutes'));

                $user = User::query()->create([
                    'user_id' => $userId,
                    'email' => $email,
                    'email_normalized' => mb_strtolower($email),
                    'password_hash' => $attributes['password'],
                    'full_name' => trim($attributes['full_name']),
                    'contact_number' => $attributes['contact_number'] ?? null,
                    'designation' => $attributes['designation'] ?? null,
                    'account_status' => 'PENDING_VERIFICATION',
                    'user_role' => 'STANDARD_USER',
                    'action_token_hash' => $token['hash'],
                    'action_token_type' => 'EMAIL_VERIFICATION',
                    'action_token_issued_at' => $now,
                    'action_token_expires_at' => $expiresAt,
                    'account_preferences' => [
                        'language' => 'en',
                        'timezone' => 'UTC',
                        'date_format' => 'ISO',
                    ],
                    'notification_preferences' => [
                        'in_app' => [
                            'assignment' => true,
                            'mention' => true,
                            'invitation' => true,
                            'due_date' => true,
                        ],
                        'email' => [
                            'assignment' => true,
                            'mention' => true,
                            'invitation' => true,
                            'due_date' => true,
                        ],
                    ],
                    'registered_at' => $now,
                    'password_changed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->activityLogger->record(
                    'ACCOUNT',
                    'REGISTERED',
                    'SUCCESS',
                    $user->user_id,
                    null,
                    'USER',
                    $user->user_id,
                    ['account_status' => $user->account_status],
                );

                try {
                    $user->notify(new VerifyAccountEmail(
                        $token['plain'],
                        config('account.action_token_ttl_minutes'),
                    ));
                } catch (Throwable) {
                    throw new ServiceUnavailableHttpException(
                        null,
                        'Verification email could not be delivered. Check SMTP settings in .env.',
                    );
                }

                return $user;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages([
                    'email' => 'An account with this email already exists.',
                ]);
            }

            throw $exception;
        }
    }

    public function login(array $credentials): array
    {
        return DB::transaction(function () use ($credentials): array {
            $now = now('UTC');
            $user = User::query()
                ->where('email_normalized', $credentials['email'])
                ->lockForUpdate()
                ->first();

            if ($user === null || ! Hash::check($credentials['password'], $user->password_hash)) {
                throw new AuthenticationException('Invalid email or password.');
            }

            if ($user->account_status === 'PENDING_VERIFICATION' || $user->email_verified_at === null) {
                throw new AuthorizationException('Verify your email before logging in.');
            }

            if ($user->account_status !== 'ACTIVE') {
                throw new AuthorizationException('This account is not active.');
            }

            return $this->issueSession($user, $now, 'LOGIN_SUCCESS');
        });
    }

    public function verifyEmail(string $token): array
    {
        return DB::transaction(function () use ($token): array {
            $now = now('UTC');
            $user = User::query()
                ->where('action_token_hash', $this->actionTokens->hash($token))
                ->where('action_token_type', 'EMAIL_VERIFICATION')
                ->where('account_status', 'PENDING_VERIFICATION')
                ->where('action_token_expires_at', '>', $now)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                throw ValidationException::withMessages([
                    'email_verification_token' => 'This verification link is invalid or expired.',
                ]);
            }

            $user->forceFill([
                'account_status' => 'ACTIVE',
                'email_verified_at' => $now,
                'action_token_hash' => null,
                'action_token_type' => null,
                'action_token_issued_at' => null,
                'action_token_expires_at' => null,
                'updated_at' => $now,
            ])->save();

            $this->activityLogger->record(
                'ACCOUNT',
                'EMAIL_VERIFIED',
                'SUCCESS',
                $user->user_id,
                $user->user_id,
                'USER',
                $user->user_id,
                ['account_status' => 'ACTIVE'],
            );

            $this->workspaces->activatePendingInvitesForUser($user);

            return $this->issueSession($user, $now, 'VERIFICATION_SESSION_CREATED');
        });
    }

    private function issueSession(User $user, CarbonInterface $now, string $action): array
    {
        $expiresAt = $now->copy()->addMinutes(config('account.session_ttl_minutes'));
        $token = $user->createToken('asana-api', ['*'], $expiresAt);

        UserSession::query()->create([
            'session_id' => (string) Str::uuid(),
            'user_id' => $user->user_id,
            'session_token_hash' => $token->accessToken->token,
            'login_at' => $now,
            'last_activity_at' => $now,
            'expires_at' => $expiresAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $user->forceFill([
            'last_login_at' => $now,
            'updated_at' => $now,
        ])->save();

        $this->activityLogger->record(
            'ACCOUNT', $action, 'SUCCESS',
            $user->user_id, $user->user_id, 'PERSONAL_ACCESS_TOKEN',
            (string) $token->accessToken->getKey(),
        );

        return [
            'user' => $user,
            'access_token' => $token->plainTextToken,
            'expires_at' => $expiresAt,
        ];
    }

    public function requestEmailChange(User $user, string $newEmail): void
    {
        if (config('mail.default') !== 'smtp') {
            throw new ServiceUnavailableHttpException(null, 'Configure SMTP in the local .env file before changing email.');
        }

        DB::transaction(function () use ($user, $newEmail): void {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedUser->account_status !== 'ACTIVE' || $lockedUser->email_verified_at === null) {
                throw new AuthorizationException('This account is not active.');
            }

            if ($newEmail === $lockedUser->email_normalized) {
                throw ValidationException::withMessages([
                    'email' => 'Enter a different email address.',
                ]);
            }

            $now = now('UTC');
            $token = $this->actionTokens->issue();
            $ttl = config('account.action_token_ttl_minutes');

            $lockedUser->forceFill([
                'pending_email' => $newEmail,
                'action_token_hash' => $token['hash'],
                'action_token_type' => 'EMAIL_CHANGE',
                'action_token_issued_at' => $now,
                'action_token_expires_at' => $now->copy()->addMinutes($ttl),
                'updated_at' => $now,
            ])->save();

            $this->activityLogger->record(
                'ACCOUNT', 'EMAIL_CHANGE_REQUESTED', 'SUCCESS',
                $lockedUser->user_id, $lockedUser->user_id, 'USER', $lockedUser->user_id,
            );

            try {
                Notification::route('mail', $newEmail)->notify(new VerifyEmailChangeEmail(
                    $token['plain'],
                    $ttl,
                ));
            } catch (Throwable) {
                throw new ServiceUnavailableHttpException(null, 'Verification email could not be delivered. Check SMTP settings in .env.');
            }
        });
    }

    public function verifyEmailChange(string $token): User
    {
        try {
            return DB::transaction(function () use ($token): User {
                $now = now('UTC');
                $user = User::query()
                    ->where('action_token_hash', $this->actionTokens->hash($token))
                    ->where('action_token_type', 'EMAIL_CHANGE')
                    ->where('account_status', 'ACTIVE')
                    ->whereNotNull('pending_email')
                    ->where('action_token_expires_at', '>', $now)
                    ->lockForUpdate()
                    ->first();

                if ($user === null) {
                    throw ValidationException::withMessages([
                        'token' => 'This email change link is invalid or expired.',
                    ]);
                }

                if (User::query()
                    ->where('email_normalized', $user->pending_email)
                    ->whereKeyNot($user->getKey())
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'This email address is already in use.',
                    ]);
                }

                $user->forceFill([
                    'email' => $user->pending_email,
                    'email_normalized' => $user->pending_email,
                    'email_verified_at' => $now,
                    'pending_email' => null,
                    'action_token_hash' => null,
                    'action_token_type' => null,
                    'action_token_issued_at' => null,
                    'action_token_expires_at' => null,
                    'updated_at' => $now,
                ])->save();

                $this->endAllSessions($user, 'SECURITY_REVOKED', $now);
                $user->tokens()->delete();

                $this->activityLogger->record(
                    'ACCOUNT', 'EMAIL_CHANGED', 'SUCCESS',
                    $user->user_id, $user->user_id, 'USER', $user->user_id,
                );

                return $user;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages([
                    'email' => 'This email address is already in use.',
                ]);
            }

            throw $exception;
        }
    }

    public function requestPasswordReset(string $email): void
    {
        if (config('mail.default') !== 'smtp') {
            throw new ServiceUnavailableHttpException(
                null,
                'Configure SMTP in the local .env file before requesting a password reset.',
            );
        }

        DB::transaction(function () use ($email): void {
            $user = User::query()
                ->where('email_normalized', mb_strtolower(trim($email)))
                ->where('account_status', 'ACTIVE')
                ->whereNotNull('email_verified_at')
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return;
            }

            $now = now('UTC');
            $token = $this->actionTokens->issue();
            $expiresAt = $now->copy()->addMinutes(config('account.action_token_ttl_minutes'));

            $user->forceFill([
                'action_token_hash' => $token['hash'],
                'action_token_type' => 'PASSWORD_RESET',
                'action_token_issued_at' => $now,
                'action_token_expires_at' => $expiresAt,
                'updated_at' => $now,
            ])->save();

            $this->activityLogger->record(
                'ACCOUNT',
                'PASSWORD_RESET_REQUESTED',
                'SUCCESS',
                $user->user_id,
                $user->user_id,
                'USER',
                $user->user_id,
            );

            try {
                $user->notify(new ResetPasswordEmail(
                    $token['plain'],
                    $user->email,
                    config('account.action_token_ttl_minutes'),
                ));
            } catch (Throwable) {
                throw new ServiceUnavailableHttpException(
                    null,
                    'Password reset email could not be delivered. Check SMTP settings in .env.',
                );
            }
        });
    }

    public function resetPassword(array $attributes): void
    {
        DB::transaction(function () use ($attributes): void {
            $now = now('UTC');
            $user = User::query()
                ->where('email_normalized', mb_strtolower(trim($attributes['email'])))
                ->where('action_token_hash', $this->actionTokens->hash($attributes['token']))
                ->where('action_token_type', 'PASSWORD_RESET')
                ->where('account_status', 'ACTIVE')
                ->whereNotNull('email_verified_at')
                ->where('action_token_expires_at', '>', $now)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                throw ValidationException::withMessages([
                    'token' => 'This password reset token is invalid or expired.',
                ]);
            }

            $user->forceFill([
                'password_hash' => $attributes['password'],
                'password_changed_at' => $now,
                'action_token_hash' => null,
                'action_token_type' => null,
                'action_token_issued_at' => null,
                'action_token_expires_at' => null,
                'updated_at' => $now,
            ])->save();

            $user->tokens()->delete();

            $this->endAllSessions($user, 'PASSWORD_RESET', $now);

            $this->activityLogger->record(
                'ACCOUNT',
                'PASSWORD_RESET',
                'SUCCESS',
                $user->user_id,
                $user->user_id,
                'USER',
                $user->user_id,
            );
        });
    }

    public function changePassword(User $user, array $attributes): void
    {
        $currentToken = $user->currentAccessToken();
        $currentTokenId = $currentToken instanceof PersonalAccessToken
            ? $currentToken->getKey()
            : null;
        $currentTokenHash = $currentToken instanceof PersonalAccessToken
            ? $currentToken->token
            : null;

        DB::transaction(function () use ($user, $attributes, $currentTokenId, $currentTokenHash): void {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! Hash::check($attributes['current_password'], $lockedUser->password_hash)) {
                throw ValidationException::withMessages([
                    'current_password' => 'The current password is incorrect.',
                ]);
            }

            $now = now('UTC');
            $lockedUser->forceFill([
                'password_hash' => $attributes['password'],
                'password_changed_at' => $now,
                'updated_at' => $now,
            ])->save();

            $tokens = $lockedUser->tokens();

            if ($currentTokenId !== null) {
                UserSession::query()
                    ->where('user_id', $lockedUser->user_id)
                    ->whereNull('ended_at')
                    ->where('session_token_hash', '!=', $currentTokenHash)
                    ->update([
                        'ended_at' => $now,
                        'end_reason' => 'PASSWORD_CHANGED',
                        'updated_at' => $now,
                    ]);
                $tokens->where('id', '!=', $currentTokenId)->delete();
            } else {
                $this->endAllSessions($lockedUser, 'PASSWORD_CHANGED', $now);
                $tokens->delete();
            }

            $this->activityLogger->record(
                'ACCOUNT',
                'PASSWORD_CHANGED',
                'SUCCESS',
                $lockedUser->user_id,
                $lockedUser->user_id,
                'USER',
                $lockedUser->user_id,
            );
        });
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            throw new AuthorizationException('A Bearer token is required to log out.');
        }

        DB::transaction(function () use ($user, $token): void {
            $now = now('UTC');

            UserSession::query()
                ->where('user_id', $user->user_id)
                ->where('session_token_hash', $token->token)
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => $now,
                    'end_reason' => 'LOGOUT',
                    'updated_at' => $now,
                ]);

            $user->tokens()->whereKey($token->getKey())->delete();

            $this->activityLogger->record(
                'ACCOUNT', 'LOGOUT', 'SUCCESS',
                $user->user_id, $user->user_id, 'USER', $user->user_id,
            );
        });
    }

    public function getSessions(User $user): array
    {
        $currentToken = $user->currentAccessToken();

        return $user->tokens()
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC'));
            })
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PersonalAccessToken $token): array => [
                'session_id' => $token->getKey(),
                'is_current' => $currentToken instanceof PersonalAccessToken
                    && $token->getKey() === $currentToken->getKey(),
                'login_at' => $token->created_at?->toIso8601String(),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'expires_at' => $token->expires_at?->toIso8601String(),
            ])
            ->all();
    }

    public function deactivateAccount(User $user, string $currentPassword): void
    {
        DB::transaction(function () use ($user, $currentPassword): void {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! Hash::check($currentPassword, $lockedUser->password_hash)) {
                throw ValidationException::withMessages([
                    'current_password' => 'The current password is incorrect.',
                ]);
            }

            if ($lockedUser->account_status !== 'ACTIVE') {
                throw new AuthorizationException('This account is not active.');
            }

            if ($lockedUser->user_role === 'Administrator') {
                throw new AuthorizationException('Main Administrator account cannot be deactivated.');
            }

            if (WorkspaceMember::query()
                ->where('user_id', $lockedUser->user_id)
                ->where('member_status', 'ACTIVE')
                ->where('workspace_role', 'WORKSPACE_OWNER')
                ->exists()) {
                throw ValidationException::withMessages([
                    'account' => 'Transfer ownership of your workspaces before deactivating your account.',
                ]);
            }

            $now = now('UTC');

            WorkspaceMember::query()
                ->where('user_id', $lockedUser->user_id)
                ->where('member_status', 'ACTIVE')
                ->update([
                    'member_status' => 'REMOVED',
                    'removed_at' => $now,
                    'removed_by_user_id' => $lockedUser->user_id,
                    'updated_at' => $now,
                ]);

            WorkspaceMember::query()
                ->where('invited_email', $lockedUser->email_normalized)
                ->where('member_status', 'INVITED')
                ->update([
                    'member_status' => 'REVOKED',
                    'invitation_token_hash' => null,
                    'responded_at' => $now,
                    'updated_at' => $now,
                ]);

            $lockedUser->forceFill([
                'account_status' => 'DEACTIVATED',
                'deactivated_at' => $now,
                'action_token_hash' => null,
                'action_token_type' => null,
                'action_token_issued_at' => null,
                'action_token_expires_at' => null,
                'pending_email' => null,
                'updated_at' => $now,
            ])->save();

            $this->endAllSessions($lockedUser, 'ACCOUNT_DEACTIVATED', $now);
            $lockedUser->tokens()->delete();

            $this->activityLogger->record(
                'ACCOUNT', 'ACCOUNT_DEACTIVATED', 'SUCCESS',
                $lockedUser->user_id, $lockedUser->user_id, 'USER', $lockedUser->user_id,
            );
        });
    }

    private function endAllSessions(User $user, string $reason, CarbonInterface $now): void
    {
        UserSession::query()
            ->where('user_id', $user->user_id)
            ->whereNull('ended_at')
            ->update([
                'ended_at' => $now,
                'end_reason' => $reason,
                'updated_at' => $now,
            ]);
    }

    public function getProfile(User $user): array
    {
        return [
            'user_id' => $user->user_id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'profile_picture_url' => $this->mediaUrl->forStorageKey($user->profile_picture_storage_key),
            'contact_number' => $user->contact_number,
            'designation' => $user->designation,
            'account_status' => $user->account_status,
            'user_role' => $user->user_role,
            'module_permissions' => $this->modulePermissions->forUser($user),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'account_preferences' => $user->account_preferences,
            'notification_preferences' => $user->notification_preferences,
            'registered_at' => $user->registered_at?->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }

    public function updatePreferences(User $user, array $attributes): User
    {
        return DB::transaction(function () use ($user, $attributes): User {
            $lockedUser = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $updates = [];

            if (array_key_exists('account_preferences', $attributes)) {
                $updates['account_preferences'] = array_replace(
                    $lockedUser->account_preferences ?? [],
                    $attributes['account_preferences'],
                );
            }

            if (array_key_exists('notification_preferences', $attributes)) {
                $updates['notification_preferences'] = array_replace_recursive(
                    $lockedUser->notification_preferences ?? [],
                    $attributes['notification_preferences'],
                );
            }

            $lockedUser->forceFill([
                ...$updates,
                'updated_at' => now('UTC'),
            ])->save();

            $this->activityLogger->record(
                'ACCOUNT',
                'PREFERENCES_UPDATED',
                'SUCCESS',
                $lockedUser->user_id,
                $lockedUser->user_id,
                'USER',
                $lockedUser->user_id,
                ['updated_sections' => array_keys($updates)],
            );

            return $lockedUser->refresh();
        });
    }

    public function updateProfile(User $user, array $attributes): User
    {
        $picture = $attributes['profile_picture'] ?? null;
        unset($attributes['profile_picture']);

        if ($picture instanceof UploadedFile) {
            $newPictureKey = $picture->store('profile-pictures/'.$user->user_id, 'local');

            if (! is_string($newPictureKey)) {
                throw new ServiceUnavailableHttpException(null, 'The profile picture could not be saved.');
            }

            $attributes['profile_picture_storage_key'] = $newPictureKey;
        } else {
            $newPictureKey = null;
        }

        if ($attributes === []) {
            throw ValidationException::withMessages([
                'profile' => 'Provide at least one profile field to update.',
            ]);
        }

        $oldPictureKey = $user->profile_picture_storage_key;

        try {
            $updatedUser = DB::transaction(function () use ($user, $attributes): User {
                $lockedUser = User::query()
                    ->whereKey($user->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedUser->forceFill([
                    ...$attributes,
                    'updated_at' => now('UTC'),
                ])->save();

                $this->activityLogger->record(
                    'ACCOUNT',
                    'PROFILE_UPDATED',
                    'SUCCESS',
                    $lockedUser->user_id,
                    $lockedUser->user_id,
                    'USER',
                    $lockedUser->user_id,
                    ['updated_fields' => array_keys($attributes)],
                );

                return $lockedUser;
            });
        } catch (Throwable $exception) {
            if ($newPictureKey !== null) {
                Storage::disk('local')->delete($newPictureKey);
            }

            throw $exception;
        }

        if (
            $newPictureKey !== null
            && is_string($oldPictureKey)
            && str_starts_with($oldPictureKey, 'profile-pictures/'.$user->user_id.'/')
        ) {
            Storage::disk('local')->delete($oldPictureKey);
        }

        return $updatedUser->refresh();
    }
}
