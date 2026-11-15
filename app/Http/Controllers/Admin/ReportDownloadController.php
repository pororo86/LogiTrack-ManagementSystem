<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportDownloadController extends Controller
{
    /** Hanya pemintanya sendiri yang boleh mengunduh laporan yang dibuatnya. */
    public function __invoke(Request $request, ReportExport $export): StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless(
            $user !== null && $user->can('reports.export') && $export->user_id === $user->id,
            403
        );

        abort_unless($export->status === 'done' && $export->file_path, 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($export->disk);
        abort_unless($disk->exists($export->file_path), 404, 'Berkas laporan sudah tidak tersedia.');

        return $disk->download(
            $export->file_path,
            'laporan-pengiriman-'.$export->month.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }
}