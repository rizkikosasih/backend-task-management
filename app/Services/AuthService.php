<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\OAuthProvider;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use function is_string;
use function parse_url;

use const PHP_URL_HOST;
use const PHP_URL_SCHEME;

use function preg_match;
use function strlen;
use function trim;

class AuthService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data): array
    {
        /** @var User $user */
        $user = User::create([
            'name' => (string) $data['name'],
            'email' => (string) $data['email'],
            'password' => Hash::make((string) $data['password']),
            'is_oauth_user' => false,
            'is_active' => true,
            'has_local_password' => true,
        ]);

        $user->assignRole($data['role'] ?? 'member');
        $user->load('roles:id,name');

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function login(array $data): array
    {
        /** @var User|null $user */
        $user = User::where('email', $data['email'])->first();

        if (
            !$user
            || !$user->has_local_password
            || !Hash::check((string) $data['password'], (string) $user->password)
        ) {
            abort(401, 'Invalid credentials');
        }

        if (!$user->is_active) {
            throw new BusinessException(
                'Akun Anda telah dinonaktifkan. Hubungi administrator.',
                ['account' => ['Akun berstatus nonaktif.']],
                403,
            );
        }

        $user->tokens()->delete();
        $user->update(['last_login_at' => now()]);
        $user->load('roles:id,name');

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }

    /**
     * @param  array<string, mixed>  $profileData
     * @return array<string, mixed>
     */
    public function loginOrRegisterViaOAuth(
        string $provider,
        string $providerId,
        string $email,
        string $name,
        array $profileData = []
    ): array {
        $avatarUrl = $this->extractSafeAvatarUrl($profileData);

        $oauthProvider = OAuthProvider::where('provider', $provider)
            ->where('provider_id', $providerId)
            ->first();

        if ($oauthProvider) {
            /** @var User $user */
            $user = $oauthProvider->user;
            $this->ensureAccountIsActive($user);

            $user->update(['last_login_at' => now()]);
            $user->tokens()->delete();
            $user->load('roles:id,name');

            $token = $user->createToken('auth_token')->plainTextToken;

            return [
                'user' => $user,
                'token' => $token,
                'is_new_account' => false,
                'is_new_provider' => false,
            ];
        }

        /** @var User|null $existingUser */
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            $this->ensureAccountIsActive($existingUser);

            OAuthProvider::create([
                'user_id' => $existingUser->id,
                'provider' => $provider,
                'provider_id' => $providerId,
                'email' => $email,
                'profile_data' => $profileData,
            ]);

            $attributes = [
                'last_login_at' => now(),
                'is_oauth_user' => true,
            ];

            if ($existingUser->avatar_url === null && $avatarUrl !== null) {
                $attributes['avatar_url'] = $avatarUrl;
            }

            $existingUser->update($attributes);
            $existingUser->tokens()->delete();
            $existingUser->load('roles:id,name');

            $token = $existingUser->createToken('auth_token')->plainTextToken;

            return [
                'user' => $existingUser,
                'token' => $token,
                'is_new_account' => false,
                'is_new_provider' => true,
                'message' => 'Account linked successfully',
            ];
        }

        /** @var User $user */
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'avatar_url' => $avatarUrl,
            'password' => Hash::make(Str::random(64)),
            'is_oauth_user' => true,
            'is_active' => true,
            'has_local_password' => false,
            'last_login_at' => now(),
        ]);

        OAuthProvider::create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_id' => $providerId,
            'email' => $email,
            'profile_data' => $profileData,
        ]);

        $user->assignRole('member');
        $user->load('roles:id,name');

        $token = $user->createToken('auth_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'is_new_account' => true,
            'is_new_provider' => true,
        ];
    }

    private function ensureAccountIsActive(User $user): void
    {
        if (!$user->is_active) {
            throw new BusinessException(
                'Akun Anda telah dinonaktifkan. Hubungi administrator.',
                ['account' => ['Akun berstatus nonaktif.']],
                403,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $profileData
     */
    private function extractSafeAvatarUrl(array $profileData): ?string
    {
        $rawAvatar = $profileData['avatar'] ?? null;
        if (!is_string($rawAvatar)) {
            return null;
        }

        $trimmed = trim($rawAvatar);
        if (
            $trimmed === ''
            || strlen($trimmed) > 2048
            || preg_match('/[\x00-\x1F\x7F\s]/', $trimmed) === 1
        ) {
            return null;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);
        $host = parse_url($trimmed, PHP_URL_HOST);

        if ($scheme !== 'https' || !is_string($host) || $host === '') {
            return null;
        }

        return $trimmed;
    }
}
