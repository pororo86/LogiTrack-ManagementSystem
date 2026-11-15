<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ValidationPhoto;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ValidationPhotoController extends Controller
{
    /** Foto asli. Disimpan di disk privat; hanya admin/staff berizin yang boleh melihatnya. */
    public function show(Request $request, ValidationPhoto $photo): StreamedResponse
    {
        $this->authorizeView($request);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($photo->disk);
        abort_unless($disk->exists($photo->file_path), 404);

        return $disk->response($photo->file_path, null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Thumbnail. Bila belum diproses worker, yang ditampilkan foto aslinya. */
    public function thumb(Request $request, ValidationPhoto $photo): StreamedResponse
    {
        $this->authorizeView($request);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($photo->disk);
        $path = $photo->thumbnail_path;

        if ($path === null || ! $disk->exists($path)) {
            return $this->show($request, $photo);
        }

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeView(Request $request): void
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user !== null && $user->can('shipments.view'), 403);
    }
}