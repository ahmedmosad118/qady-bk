<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Requests\Auth\UploadAvatarRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Authenticate a user and issue a Sanctum personal access token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $user->isActive()) {
            return response()->json([
                'success' => false,
                'message' => __('auth.inactive'),
            ], 403);
        }

        // Prune excessively old tokens if count exceeds limit to avoid table bloat without terminating active concurrent tabs.
        if ($user->tokens()->where('name', 'spa')->count() > 15) {
            $user->tokens()->where('name', 'spa')->oldest()->limit(5)->delete();
        }

        return response()->json([
            'success' => true,
            'message' => __('auth.login_success'),
            'data' => [
                'token' => $user->createToken('spa')->plainTextToken,
                'user' => $this->payload($user),
            ],
        ]);
    }

    /**
     * Return the currently authenticated user.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'user' => $this->payload($request->user()),
            ],
        ]);
    }

    /**
     * Revoke the token used for the current request.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => __('auth.logged_out'),
        ]);
    }

    /**
     * Update the authenticated user's profile details.
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('auth.profile_updated'),
            'data' => [
                'user' => $this->payload($user->fresh()),
            ],
        ]);
    }

    /**
     * Upload and replace the authenticated user's profile avatar.
     */
    public function uploadAvatar(UploadAvatarRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $file = $request->file('avatar');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        $path = $file->storeAs("avatars/{$user->id}", Str::uuid()->toString().'.'.$extension, 'public');

        if ($path === false) {
            return response()->json([
                'success' => false,
                'message' => __('auth.avatar_upload_failed'),
            ], 500);
        }

        $oldPath = $user->avatar_path;
        $user->avatar_path = $path;
        $user->save();

        if (! empty($oldPath) && $oldPath !== $path) {
            Storage::disk('public')->delete($oldPath);
        }

        $payload = $this->payload($user->fresh());

        return response()->json([
            'success' => true,
            'message' => __('auth.avatar_updated'),
            'avatar_url' => $payload['avatar_url'],
            'user' => $payload,
            'data' => [
                'avatar_url' => $payload['avatar_url'],
                'user' => $payload,
            ],
        ]);
    }

    /**
     * Change the authenticated user's password and revoke other active tokens.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->password = Hash::make((string) $request->validated('new_password'));
        $user->save();

        $currentToken = $user->currentAccessToken();
        if ($currentToken instanceof PersonalAccessToken) {
            $user->tokens()->where('id', '!=', $currentToken->id)->delete();
        }

        return response()->json([
            'success' => true,
            'message' => __('auth.password_changed'),
        ]);
    }

    /**
     * Serialize the authenticated user for the SPA auth store.
     */
    protected function payload(User $user): array
    {
        $user->loadMissing('roles');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status instanceof UserStatus ? $user->status->value : $user->status,
            'avatar_url' => $user->avatar_url,
            'is_super_admin' => $user->isSuperAdmin(),
            'roles' => $user->getRoleNames()->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
        ];
    }
}
