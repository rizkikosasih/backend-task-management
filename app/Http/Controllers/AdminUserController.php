<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\Admin\ChangeUserRoleRequest;
use App\Http\Requests\Admin\ChangeUserStatusRequest;
use App\Http\Requests\Admin\IndexUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Http\JsonResponse;

class AdminUserController extends Controller
{
    public function __construct(protected AdminUserService $adminUserService) {}

    public function index(IndexUserRequest $request): JsonResponse
    {
        $users = $this->adminUserService->getUsers($request->validated());

        return ApiResponse::paginated(
            $users,
            UserResource::class,
            'Users retrieved successfully',
        );
    }

    public function changeRole(ChangeUserRoleRequest $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        $modifiedUser = $this->adminUserService->changeRole(
            $actor,
            $user,
            (string) $validated['role'],
        );

        return ApiResponse::success(
            new UserResource($modifiedUser),
            'User role changed successfully',
        );
    }

    public function changeStatus(ChangeUserStatusRequest $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        $isActive = (bool) $validated['is_active'];

        $modifiedUser = $this->adminUserService->changeStatus($actor, $user, $isActive);

        return ApiResponse::success(
            new UserResource($modifiedUser),
            $isActive ? 'User reactivated successfully' : 'User deactivated successfully',
        );
    }
}
