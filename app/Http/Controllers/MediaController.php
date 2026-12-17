<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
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

        $isWorkspaceLogo = str_starts_with($storageKey, 'workspace-logos/')
            && Workspace::query()
                ->where('logo_storage_key', $storageKey)
                ->whereHas('members', fn ($query) => $query
                    ->where('user_id', $user->user_id)
                    ->where('member_status', 'ACTIVE'))
                ->exists();

        if (! $isOwnProfilePicture && ! $isWorkspaceLogo) {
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
