<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSession;
use App\Notifications\ResetPasswordEmail;
use App\Notifications\VerifyAccountEmail;
use App\Services\Common\ActionTokenService;
use App\Services\Common\ActivityLogger;
use App\Services\Common\MediaUrl;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
                    $verificationUrl = route('api.v1.auth.verify-email', ['token' => $token['plain']]);
                    $user->notify(new VerifyAccountEmail(
                        $verificationUrl,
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
        $now = now('UTC');
        $expiresAt = $now->copy()->addMinutes(config('account.session_ttl_minutes'));

        $login = DB::transaction(function () use ($credentials, $now, $expiresAt): array {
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

            $token = $user->createToken('asana-api', ['*'], $expiresAt);

            $user->forceFill([
                'last_login_at' => $now,
                'updated_at' => $now,
            ])->save();

            $this->activityLogger->record(
                'ACCOUNT',
                'LOGIN_SUCCESS',
                'SUCCESS',
                $user->user_id,
                $user->user_id,
                'PERSONAL_ACCESS_TOKEN',
                (string) $token->accessToken->getKey(),
            );

            return [
                'user' => $user,
                'access_token' => $token->plainTextToken,
            ];
        });

        return [
            'user' => $login['user'],
            'access_token' => $login['access_token'],
            'expires_at' => $expiresAt,
        ];
    }

    public function verifyEmail(string $token): User
    {
        return DB::transaction(function () use ($token): User {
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
                    'token' => 'This verification link is invalid or expired.',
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

            return $user;
        });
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

            UserSession::query()
                ->where('user_id', $user->user_id)
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => $now,
                    'end_reason' => 'PASSWORD_RESET',
                    'updated_at' => $now,
                ]);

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

        DB::transaction(function () use ($user, $attributes, $currentTokenId): void {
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
                $tokens->where('id', '!=', $currentTokenId)->delete();
            } else {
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
