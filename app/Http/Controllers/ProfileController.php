<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ModifyProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function __construct(protected ProfileService $profileService) {}

    public function modify(ModifyProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $modifiedUser = $this->profileService->modifyProfile(
            $user,
            $request->validated(),
            $request->file('avatar'),
        );

        return ApiResponse::success(
            [
                'user' => new UserResource($modifiedUser),
                'roles' => $modifiedUser->getRoleNames(),
                'permissions' => $modifiedUser->getAllPermissions(),
            ],
            'Profile modified successfully',
        );
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->profileService->changePassword(
            $user,
            $request->validated(),
            $user->currentAccessToken(),
        );

        return ApiResponse::success(
            [
                'has_local_password' => $result['has_local_password'],
                'revoked_other_sessions' => $result['revoked_other_sessions'],
            ],
            $result['was_initial_setup']
                ? 'Initial password set successfully'
                : 'Password changed successfully',
        );
    }
}
