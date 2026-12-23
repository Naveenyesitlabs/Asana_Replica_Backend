<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\DeactivateAccountRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\UpdatePreferencesRequest;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Http\Requests\Auth\VerifyRegistrationEmailRequest;
use App\Services\AuthService;
use App\Services\Common\ModulePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthController extends Controller
{
    public function register(RegisterRequest $request, AuthService $auth): JsonResponse
    {
        $user = $auth->register($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Registration successful. Check your email to verify your account.',
            'data' => [
                'user' => [
                    'user_id' => $user->user_id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'account_status' => $user->account_status,
                    'email_verified' => false,
                ],
                'verification_email_sent' => true,
            ],
        ], 201);
    }

    public function login(LoginRequest $request, AuthService $auth, ModulePermissions $permissions): JsonResponse
    {
        try {
            $session = $auth->login($request->validated());
        } catch (AuthenticationException) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        } catch (AuthorizationException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 403);
        }

        $user = $session['user'];

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'access_token' => $session['access_token'],
                'token_type' => 'Bearer',
                'expires_at' => $session['expires_at']->toIso8601String(),
                'user' => [
                    'user_id' => $user->user_id,
                    'full_name' => $user->full_name,
                    'email' => $user->email,
                    'account_status' => $user->account_status,
                    'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                    'user_role' => $user->user_role,
                    'module_permissions' => $permissions->forUser($user),
                ],
            ],
        ]);
    }

    public function logout(Request $request, AuthService $auth): JsonResponse
    {
        $auth->logout($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    public function mySessions(Request $request, AuthService $auth): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Sessions fetched successfully.',
            'data' => ['sessions' => $auth->getSessions($request->user())],
        ]);
    }

    public function deactivateAccount(DeactivateAccountRequest $request, AuthService $auth): JsonResponse
    {
        $auth->deactivateAccount($request->user(), $request->validated('current_password'));

        return response()->json([
            'success' => true,
            'message' => 'Account deactivated successfully.',
        ]);
    }

    public function verifyEmail(VerifyRegistrationEmailRequest $request, AuthService $auth): JsonResponse
    {
        $session = $auth->verifyEmail($request->validated('email_verification_token'));

        return response()->json([
            'success' => true,
            'message' => 'Email verified. Your account is active.',
            'data' => [
                'accessToken' => $session['access_token'],
                'user' => $auth->getProfile($session['user']),
                'isProfileVerified' => true,
            ],
        ]);
    }

    public function verifyEmailChange(VerifyEmailRequest $request, AuthService $auth): JsonResponse
    {
        $user = $auth->verifyEmailChange($request->validated('token'));

        return response()->json([
            'success' => true,
            'message' => 'Email changed successfully. Please log in again.',
            'data' => ['email' => $user->email],
        ]);
    }

    public function forgotPassword(ForgotPasswordRequest $request, AuthService $auth): JsonResponse
    {
        $auth->requestPasswordReset($request->validated('email'));

        return response()->json([
            'success' => true,
            'message' => 'If an active account matches this email, password reset instructions have been sent.',
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request, AuthService $auth): JsonResponse
    {
        $auth->resetPassword($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Password reset successful. Please log in with your new password.',
        ]);
    }

    public function changePassword(ChangePasswordRequest $request, AuthService $auth): JsonResponse
    {
        $auth->changePassword($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully. Other active tokens were revoked.',
        ]);
    }

    public function myProfile(Request $request, AuthService $auth): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Profile fetched successfully.',
            'data' => [
                'profile' => $auth->getProfile($request->user()),
            ],
        ]);
    }

    public function updateProfile(UpdateProfileRequest $request, AuthService $auth): JsonResponse
    {
        $attributes = $request->validated();
        $newEmail = $attributes['email'] ?? null;
        unset($attributes['email']);

        if ($newEmail === $request->user()->email_normalized) {
            $newEmail = null;
        }

        $user = $attributes === [] ? $request->user() : $auth->updateProfile($request->user(), $attributes);

        if ($newEmail !== null) {
            $auth->requestEmailChange($user, $newEmail);
        }

        return response()->json([
            'success' => true,
            'message' => $newEmail !== null ? 'Profile updated. Verify your new email address using the link sent to it.' : 'Profile updated successfully.',
            'data' => [
                'profile' => $auth->getProfile($user),
            ],
        ]);
    }

    public function updatePreferences(UpdatePreferencesRequest $request, AuthService $auth): JsonResponse
    {
        $user = $auth->updatePreferences($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Preferences updated successfully.',
            'data' => [
                'account_preferences' => $user->account_preferences,
                'notification_preferences' => $user->notification_preferences,
            ],
        ]);
    }

}
