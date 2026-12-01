<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

use function is_string;
use function mb_strtolower;
use function str_replace;
use function trim;

class AdminUserService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function getUsers(array $filters): LengthAwarePaginator
    {
        if (Gate::denies('viewAny', User::class)) {
            throw new AuthorizationException('You do not have permission to view users.');
        }

        $search = isset($filters['search']) && is_string($filters['search'])
            ? trim($filters['search'])
            : '';
        $role = isset($filters['role']) && is_string($filters['role']) && $filters['role'] !== ''
            ? $filters['role']
            : null;
        $status = isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== ''
            ? $filters['status']
            : null;
        $perPage = (int) ($filters['per_page'] ?? 10);

        $query = User::query()
            ->select([
                'id',
                'name',
                'email',
                'avatar_url',
                'is_active',
                'is_oauth_user',
                'has_local_password',
                'last_login_at',
                'deactivated_at',
                'created_at',
                'updated_at',
            ])
            ->with(['roles:id,name']);

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search));
            $pattern = '%'.$escaped.'%';

            $query->where(static function (Builder $subQuery) use ($pattern): void {
                $subQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        if ($role !== null) {
            $query->whereHas('roles', static function (Builder $roleQuery) use ($role): void {
                $roleQuery->where('name', $role);
            });
        }

        if ($status !== null) {
            $query->where('is_active', $status === 'active');
        }

        /** @var LengthAwarePaginator<int, User> $paginator */
        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return $paginator;
    }

    public function changeRole(User $actor, User $target, string $role): User
    {
        if (Gate::denies('changeRole', $target)) {
            throw new AuthorizationException('You do not have permission to change user roles.');
        }

        if ($actor->id === $target->id && $role !== 'admin') {
            throw new BusinessException(
                'Administrator tidak dapat menurunkan perannya sendiri.',
                ['role' => ['Anda tidak dapat menurunkan peran akun Anda sendiri.']],
                422,
            );
        }

        /** @var User $modifiedUser */
        $modifiedUser = DB::transaction(function () use ($target, $role): User {
            $lockedUsers = $this->lockTargetAndActiveAdmins($target);
            /** @var User $lockedTarget */
            $lockedTarget = $lockedUsers->get($target->id) ?? User::query()->lockForUpdate()->findOrFail($target->id);
            $activeAdminCount = $this->countActiveAdmins($lockedUsers);

            if ($lockedTarget->hasRole('admin') && $lockedTarget->is_active && $role !== 'admin' && $activeAdminCount <= 1) {
                throw new BusinessException(
                    'Tidak dapat menurunkan peran administrator aktif terakhir di sistem.',
                    ['role' => ['Sistem wajib memiliki minimal satu administrator aktif.']],
                    422,
                );
            }

            $lockedTarget->syncRoles([$role]);

            return $lockedTarget->load('roles:id,name');
        });

        Log::info('Admin changed user role', [
            'actor_id' => $actor->id,
            'target_user_id' => $modifiedUser->id,
            'new_role' => $role,
        ]);

        return $modifiedUser;
    }

    public function changeStatus(User $actor, User $target, bool $isActive): User
    {
        if (Gate::denies('changeStatus', $target)) {
            throw new AuthorizationException('You do not have permission to change user status.');
        }

        if ($actor->id === $target->id && !$isActive) {
            throw new BusinessException(
                'Administrator tidak dapat mendeaktivasi akunnya sendiri.',
                ['is_active' => ['Anda tidak dapat menonaktifkan akun Anda sendiri.']],
                422,
            );
        }

        /** @var User $modifiedUser */
        $modifiedUser = DB::transaction(function () use ($target, $isActive): User {
            $lockedUsers = $this->lockTargetAndActiveAdmins($target);
            /** @var User $lockedTarget */
            $lockedTarget = $lockedUsers->get($target->id) ?? User::query()->lockForUpdate()->findOrFail($target->id);
            $activeAdminCount = $this->countActiveAdmins($lockedUsers);

            if (!$isActive && $lockedTarget->hasRole('admin') && $lockedTarget->is_active && $activeAdminCount <= 1) {
                throw new BusinessException(
                    'Tidak dapat mendeaktivasi administrator aktif terakhir di sistem.',
                    ['is_active' => ['Sistem wajib memiliki minimal satu administrator aktif.']],
                    422,
                );
            }

            if (!$isActive) {
                $lockedTarget->forceFill([
                    'is_active' => false,
                    'deactivated_at' => $lockedTarget->deactivated_at ?? now(),
                ])->save();

                $lockedTarget->tokens()->delete();
            } else {
                $lockedTarget->forceFill([
                    'is_active' => true,
                    'deactivated_at' => null,
                ])->save();
            }

            return $lockedTarget->load('roles:id,name');
        });

        Log::info('Admin changed user account status', [
            'actor_id' => $actor->id,
            'target_user_id' => $modifiedUser->id,
            'is_active' => $isActive,
        ]);

        return $modifiedUser;
    }

    /**
     * @return Collection<int, User>
     */
    private function lockTargetAndActiveAdmins(User $target): Collection
    {
        return User::query()
            ->where(static function (Builder $query) use ($target): void {
                $query->whereKey($target->id)
                    ->orWhere(static function (Builder $adminQuery): void {
                        $adminQuery->where('is_active', true)->role('admin');
                    });
            })
            ->with('roles:id,name')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function countActiveAdmins(Collection $users): int
    {
        return $users
            ->filter(static fn (User $user): bool => $user->is_active && $user->hasRole('admin'))
            ->count();
    }
}
