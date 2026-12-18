<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final class MediaController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $storageKey = $request->query('key');
        $savedKey = $user->profile_picture_storage_key;

        if (! is_string($storageKey) || $user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            return $this->notFound();
        }

        $isOwnProfilePicture = is_string($savedKey)
            && hash_equals($savedKey, $storageKey)
            && str_starts_with($storageKey, 'profile-pictures/'.$user->user_id.'/');

        $picturePath = explode('/', $storageKey, 3);
        $isFellowMemberPicture = count($picturePath) === 3
            && $picturePath[0] === 'profile-pictures'
            && User::query()
                ->whereKey($picturePath[1])
                ->where('profile_picture_storage_key', $storageKey)
                ->exists()
            && WorkspaceMember::query()
                ->where('user_id', $picturePath[1])
                ->where('member_status', 'ACTIVE')
                ->whereIn('workspace_id', WorkspaceMember::query()
                    ->select('workspace_id')
                    ->where('user_id', $user->user_id)
                    ->where('member_status', 'ACTIVE'))
                ->exists();

        $isWorkspaceLogo = str_starts_with($storageKey, 'workspace-logos/')
            && Workspace::query()
                ->where('logo_storage_key', $storageKey)
                ->whereHas('members', fn ($query) => $query
                    ->where('user_id', $user->user_id)
                    ->where('member_status', 'ACTIVE'))
                ->exists();

        if (! $isOwnProfilePicture && ! $isFellowMemberPicture && ! $isWorkspaceLogo) {
            return $this->notFound();
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($storageKey)) {
            return $this->notFound();
        }

        return $disk->response($storageKey, null, [
            'Cache-Control' => 'private, max-age=300',
        ], 'inline');
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Media not found.',
        ], 404);
    }
}
