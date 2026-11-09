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
    /** Foto disimpan di disk privat; hanya admin/staff berizin yang boleh melihatnya. */
    public function show(Request $request, ValidationPhoto $photo): StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user !== null && $user->can('shipments.view'), 403);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($photo->disk);
        abort_unless($disk->exists($photo->file_path), 404);

        return $disk->response($photo->file_path, null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}