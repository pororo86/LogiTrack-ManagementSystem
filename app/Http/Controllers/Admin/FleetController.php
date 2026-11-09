<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FleetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class FleetController extends Controller
{
    public function index(Request $request, FleetService $fleet): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        abort_unless($user !== null && $user->can('monitoring.view'), 403);

        // Cache pendek: banyak tab admin terbuka tidak membebani database.
        $data = Cache::remember('fleet:snapshot', 5, fn () => $fleet->snapshot());

        return response()->json($data)->header('Cache-Control', 'no-store');
    }
}