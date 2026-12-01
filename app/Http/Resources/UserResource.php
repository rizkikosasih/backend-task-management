<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => $this->resolveAvatarUrl($this->avatar_url),
            'is_active' => (bool) $this->is_active,
            'is_oauth_user' => (bool) $this->is_oauth_user,
            'has_local_password' => (bool) $this->has_local_password,
            'roles' => $this->relationLoaded('roles')
                ? $this->roles->pluck('name')->values()->all()
                : $this->getRoleNames()->values()->all(),
            'last_login_at' => $this->last_login_at?->toISOString(),
            'deactivated_at' => $this->deactivated_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    private function resolveAvatarUrl(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (str_starts_with($value, 'https://') || str_starts_with($value, 'http://')) {
            return $value;
        }

        return Storage::disk('public')->url($value);
    }
}
