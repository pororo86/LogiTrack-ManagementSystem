<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ShipmentReportExporter;
use App\Support\Period;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __invoke(Request $request, ShipmentReportExporter $exporter): StreamedResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user !== null && $user->can('reports.export'), 403);

        $period = Period::month($request->query('month'));

        return response()->streamDownload(function () use ($exporter, $period) {
            $out = fopen('php://output', 'w');
            $exporter->write($out, $period);
            fclose($out);
        }, 'laporan-pengiriman-'.$period->ym.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}