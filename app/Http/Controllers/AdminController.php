<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\SetModulePermissionRequest;
use App\Models\User;
use App\Services\Common\ModulePermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AdminController extends Controller
{
    public function getUserPermissions(Request $request, ModulePermissions $permissions): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:254']]);
        $user = $this->findUser($request->string('email')->toString());

        return response()->json(['success' => true, 'data' => [
            'user_id' => $user->user_id,
            'email' => $user->email,
            'user_role' => $user->user_role,
            'module_permissions' => $permissions->forUser($user),
        ]]);
    }

    public function setModulePermission(SetModulePermissionRequest $request, ModulePermissions $permissions): JsonResponse
    {
        $data = $request->validated();
        $user = $this->findUser($data['email']);
        if ($user->user_role === 'Administrator') {
            throw ValidationException::withMessages(['email' => 'Main Administrator permissions cannot be changed.']);
        }
        if ($data['write'] && ! $data['read']) {
            throw ValidationException::withMessages(['read' => 'Write access requires read access.']);
        }

        $saved = $permissions->set($request->user(), $user, $data['module'], (bool) $data['read'], (bool) $data['write']);

        return response()->json(['success' => true, 'message' => 'Module permission updated successfully.', 'data' => [
            'user_id' => $user->user_id,
            'email' => $user->email,
            'module_permissions' => $saved,
        ]]);
    }

    private function findUser(string $email): User
    {
        $user = User::query()->where('email_normalized', strtolower($email))->first();
        if (! $user) {
            throw ValidationException::withMessages(['email' => 'User not found.']);
        }

        return $user;
    }
}
