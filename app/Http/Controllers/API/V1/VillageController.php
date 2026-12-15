<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VillageResource;
use App\Models\Village;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VillageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'city_id'  => ['nullable', 'integer'],
            'search'   => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $villages = Village::query()
            ->when($request->filled('city_id'), fn ($q) => $q->where('CITY_ID', $request->city_id))
            ->when($request->filled('search'), fn ($q) => $q->where('VILLAGE_NAME', 'like', '%' . $request->search . '%'))
            ->orderByRaw('VILLAGE_SORT IS NULL, VILLAGE_SORT')
            ->orderBy('VILLAGE_NAME')
            ->paginate($request->integer('per_page', 100));

        return VillageResource::collection($villages);
    }
}
