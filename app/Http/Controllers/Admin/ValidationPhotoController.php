<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ValidationPhoto;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ValidationPhotoController extends Controller
{
    /**
     * Foto asli. Hanya admin/staff berizin yang dapat melihatnya.
     */
    public function show(Request $request, ValidationPhoto $photo): Response
    {
        $this->authorizeView($request);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($photo->disk);

        abort_unless($disk->exists($photo->file_path), 404);

        return $this->deliverPhoto(
            $disk,
            $photo->disk,
            $photo->file_path,
            $photo->mime_type,
            'private, max-age=3600'
        );
    }

    /**
     * Thumbnail. Jika belum tersedia, gunakan foto asli.
     */
    public function thumb(Request $request, ValidationPhoto $photo): Response
    {
        $this->authorizeView($request);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($photo->disk);

        $path = $photo->thumbnail_path;

        if ($path === null || ! $disk->exists($path)) {
            return $this->show($request, $photo);
        }

        return $this->deliverPhoto(
            $disk,
            $photo->disk,
            $path,
            'image/jpeg',
            'private, max-age=86400'
        );
    }

    /**
     * Shared disk menggunakan internal Nginx redirect.
     * Disk lainnya tetap dikirim melalui PHP.
     */
    private function deliverPhoto(
        FilesystemAdapter $disk,
        string $diskName,
        string $path,
        string $mimeType,
        string $cacheControl
    ): Response {
        $prefix = trim(
            (string) config('logitrack.photo.accel_redirect', '')
        );

        if ($diskName === 'shared' && $prefix !== '') {
            $redirectPath = rtrim($prefix, '/') . '/' . ltrim($path, '/');

            return response('', 200, [
                'X-Accel-Redirect' => $redirectPath,
                'Content-Type' => $mimeType,
                'Cache-Control' => $cacheControl,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // S3/R2: izin sudah diperiksa di atas; browser mengambil foto langsung dari penyimpanan
        // lewat link sementara, jadi server tidak ikut mengalirkan byte foto.
        if (config("filesystems.disks.{$diskName}.driver") === 's3') {
            try {
                $url = $disk->temporaryUrl(
                    $path,
                    now()->addMinutes(max(1, (int) config('logitrack.photo.signed_url_minutes', 5))),
                    [
                        'ResponseContentType' => $mimeType,
                        'ResponseContentDisposition' => 'inline',
                    ],
                );

                return redirect()->away($url)->withHeaders([
                    // Link berubah tiap kali; jangan simpan redirect-nya lebih lama dari umur link.
                    'Cache-Control' => 'private, no-store',
                    'Referrer-Policy' => 'no-referrer',
                ]);
            } catch (\Throwable $e) {
                report($e);
                // Jatuh ke pengiriman lewat PHP di bawah.
            }
        }

        return $disk->response($path, null, [
            'Content-Type' => $mimeType,
            'Cache-Control' => $cacheControl,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeView(Request $request): void
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_unless(
            $user !== null && $user->can('shipments.view'),
            403
        );
    }
}
