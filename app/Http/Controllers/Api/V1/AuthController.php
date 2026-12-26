<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $email = Str::lower(trim($data['email']));
        $user = User::where('email', $email)->first();
        $passwordHash = $user->password ?? Hash::make(Str::random(32));

        if (! Hash::check($data['password'], $passwordHash) || ! $user?->is_active) {
            return response()->json(['message' => 'The provided credentials are invalid.'], 401);
        }

        $user->load('role');
        if (isset($data['token_name'])) {
            $token = $user->createToken($data['token_name'])->plainTextToken;

            return response()->json(['data' => ['user' => (new UserResource($user))->resolve(), 'token' => $token], 'message' => 'Login successful.']);
        }

        if (! $request->hasSession()) {
            throw ValidationException::withMessages(['token_name' => ['A token name is required for a non-session client.']]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['data' => (new UserResource($user))->resolve(), 'message' => 'Login successful.']);
    }

    public function logout(Request $request): JsonResponse
    {
        if ($request->hasSession() && Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json(['data' => null, 'message' => 'Logout successful.']);
    }

    public function me(Request $request): JsonResponse
    {
        $request->user()->load('role');

        return response()->json(['data' => (new UserResource($request->user()))->resolve(), 'message' => 'User retrieved successfully.']);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink(['email' => Str::lower(trim($request->validated('email'))), 'is_active' => true]);

        return response()->json(['data' => null, 'message' => 'If the account exists, a reset link has been sent.']);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $credentials['email'] = Str::lower(trim($credentials['email']));
        $credentials['is_active'] = true;

        $status = DB::transaction(function () use ($credentials): string {
            return Password::reset($credentials, function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
                event(new PasswordReset($user));
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => ['The reset link is invalid or expired.']]);
        }

        return response()->json(['data' => null, 'message' => 'Password reset successfully.']);
    }
}
