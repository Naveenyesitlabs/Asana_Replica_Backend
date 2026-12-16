<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Services\AuthService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;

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

    public function login(LoginRequest $request, AuthService $auth): JsonResponse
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
                ],
            ],
        ]);
    }

    public function verifyEmail(VerifyEmailRequest $request, AuthService $auth): JsonResponse
    {
        $user = $auth->verifyEmail($request->validated('token'));

        return response()->json([
            'success' => true,
            'message' => 'Email verified. Your account is active.',
            'data' => [
                'user_id' => $user->user_id,
                'account_status' => $user->account_status,
                'email_verified_at' => $user->email_verified_at->toIso8601String(),
            ],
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

}
