<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    public function summary(Request $request): JsonResponse
    {
        $days = min(max((int) $request->query('days', 30), 7), 90);

        return ApiResponse::success(
            $this->reports->summaryFor($request->user()->driver, $days),
            'Ringkasan laporan'
        );
    }
}