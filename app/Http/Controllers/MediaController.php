<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

final class MediaController extends Controller
{
    public function show(Request $request): Response
    {
        $storageKey = $request->query('key');

        if (! is_string($storageKey)) {
            return $this->notFound();
        }

        $picturePath = explode('/', $storageKey, 3);
        $isProfilePicture = count($picturePath) === 3
            && $picturePath[0] === 'profile-pictures'
            && $this->isImageFileName($picturePath[2])
            && User::query()
                ->whereKey($picturePath[1])
                ->where('profile_picture_storage_key', $storageKey)
                ->exists();

        $logoPath = explode('/', $storageKey, 3);
        $isWorkspaceLogo = count($logoPath) === 3
            && $logoPath[0] === 'workspace-logos'
            && $this->isImageFileName($logoPath[2])
            && Workspace::query()
                ->whereKey($logoPath[1])
                ->where('logo_storage_key', $storageKey)
                ->exists();

        if (! $isProfilePicture && ! $isWorkspaceLogo) {
            return $this->notFound();
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($storageKey)) {
            return $this->notFound();
        }

        return $disk->response($storageKey, null, [
            'Cache-Control' => 'public, max-age=300',
        ], 'inline');
    }

    private function isImageFileName(string $fileName): bool
    {
        return (bool) preg_match('/\A[a-zA-Z0-9]{40}\.(?:jpe?g|png|webp)\z/i', $fileName);
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Media not found.',
        ], 404);
    }
}
