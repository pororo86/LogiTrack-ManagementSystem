<?php

namespace App\Http\Controllers\Api;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $type = $request->query('type') === 'warehouse' ? 'warehouse' : 'customer';

        $companies = Company::query()
            ->where('type', $type)
            ->where('status', CompanyStatus::Active->value)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->when($request->query('search'), function ($q, $search) {
                $term = '%'.mb_strtolower($search).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(address) LIKE ?', [$term]));
            })
            ->orderBy('name')
            ->limit(100)
            ->get();

        return ApiResponse::success([
            'items' => CompanyResource::collection($companies)->resolve(),
        ], 'Daftar perusahaan tujuan');
    }
}