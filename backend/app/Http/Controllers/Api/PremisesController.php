<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Premises;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PremisesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $columns = ['premises.id', 'name', 'address', 'latitude', 'longitude', 'radius_meters'];
        $premises = $request->user()->premises()->where('active', true)->orderBy('name')->get($columns);
        // Staff without an assigned location can still mark attendance at any active premises.
        if ($premises->isEmpty()) {
            $premises = Premises::query()->where('active', true)->orderBy('name')->get($columns);
        }

        return response()->json(['data' => $premises]);
    }
}
