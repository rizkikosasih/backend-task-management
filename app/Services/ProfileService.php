<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;

use function array_key_exists;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

use function str_contains;
use function str_starts_with;

use Throwable;

class ProfileService
{
    /**
     * @var array<string, string>
     */
    private const array ALLOWED_AVATAR_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    public function modifyProfile(User $user, array $data, ?UploadedFile $avatarFile = null): User
    {
        $storedLocalPath = null;
        $attributes = [];

        if (array_key_exists('name', $data)) {
            $attributes['name'] = (string) $data['name'];
        }

        if ($avatarFile instanceof UploadedFile) {
            $storedLocalPath = $this->storeAvatarFile($user, $avatarFile);
            $attributes['avatar_url'] = $storedLocalPath;
        } elseif (array_key_exists('avatar_url', $data)) {
            $attributes['avatar_url'] = $data['avatar_url'];
        }

        $previousAvatarPath = null;

        try {
            $modifiedUser = DB::transaction(function () use ($user, $attributes, &$previousAvatarPath): User {
                /** @var User $lockedUser */
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $previousAvatarPath = $lockedUser->avatar_url;
                $lockedUser->fill($attributes);
                $lockedUser->save();

                return $lockedUser->load('roles:id,name');
            });
        } catch (Throwable $exception) {
            if ($storedLocalPath !== null) {
                $this->deleteLocalAvatarIfManaged($storedLocalPath);
            }

            throw $exception;
        }

        $user->setRawAttributes($modifiedUser->getAttributes(), true);

        if (
            array_key_exists('avatar_url', $attributes)
            && $previousAvatarPath !== $attributes['avatar_url']
        ) {
            $this->deleteLocalAvatarIfManaged($previousAvatarPath);
        }

        return $modifiedUser;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{has_local_password: bool, was_initial_setup: bool, revoked_other_sessions: int}
     */
    public function changePassword(User $user, array $data, mixed $currentToken = null): array
    {
        $newPassword = (string) $data['password'];
        $currentPassword = isset($data['current_password']) ? (string) $data['current_password'] : '';

        /** @var array{has_local_password: bool, was_initial_setup: bool, revoked_other_sessions: int} $result */
        $result = DB::transaction(function () use ($user, $newPassword, $currentPassword, $currentToken): array {
            /** @var User $lockedUser */
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $wasInitialSetup = !$lockedUser->has_local_password;

            if (!$wasInitialSetup) {
                if (!Hash::check($currentPassword, (string) $lockedUser->password)) {
                    throw ValidationException::withMessages([
                        'current_password' => ['Kata sandi saat ini tidak cocok.'],
                    ]);
                }

                if (Hash::check($newPassword, (string) $lockedUser->password)) {
                    throw ValidationException::withMessages([
                        'password' => ['Kata sandi baru tidak boleh sama dengan kata sandi saat ini.'],
                    ]);
                }
            }

            $lockedUser->forceFill([
                'password' => Hash::make($newPassword),
                'has_local_password' => true,
            ])->save();

            $revokedCount = $this->revokeOtherTokens($lockedUser, $currentToken);

            return [
                'has_local_password' => true,
                'was_initial_setup' => $wasInitialSetup,
                'revoked_other_sessions' => $revokedCount,
            ];
        });

        Log::info('User password modified', [
            'user_id' => $user->id,
            'was_initial_setup' => $result['was_initial_setup'],
            'revoked_other_sessions' => $result['revoked_other_sessions'],
        ]);

        return $result;
    }

    private function storeAvatarFile(User $user, UploadedFile $file): string
    {
        $mimeType = (string) $file->getMimeType();
        $extension = self::ALLOWED_AVATAR_MIME_MAP[$mimeType] ?? null;

        if ($extension === null) {
            throw ValidationException::withMessages([
                'avatar' => ['Tipe berkas avatar harus berupa JPEG, PNG, atau WebP.'],
            ]);
        }

        $directory = "avatars/{$user->id}";
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = Storage::disk('public')->putFileAs($directory, $file, $filename);

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                'avatar' => ['Gagal menyimpan berkas avatar.'],
            ]);
        }

        return $storedPath;
    }

    private function deleteLocalAvatarIfManaged(?string $path): void
    {
        if (
            $path === null
            || $path === ''
            || str_starts_with($path, 'https://')
            || str_starts_with($path, 'http://')
            || str_contains($path, '..')
            || !str_starts_with($path, 'avatars/')
        ) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    private function revokeOtherTokens(User $user, mixed $currentToken): int
    {
        if ($currentToken instanceof PersonalAccessToken) {
            return (int) $user->tokens()->whereKeyNot($currentToken->id)->delete();
        }

        return 0;
    }
}
