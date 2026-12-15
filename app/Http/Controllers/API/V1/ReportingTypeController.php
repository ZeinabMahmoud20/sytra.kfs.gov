<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReportingTypeResource;
use App\Models\ReportingType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReportingTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $reportingTypes = ReportingType::orderBy('REPORT_SORT')
            ->paginate($request->integer('per_page', 20));

        $authorities = ReportingType::whereNotNull('AUTHORITY')
            ->distinct()
            ->pluck('AUTHORITY');

        return ReportingTypeResource::collection($reportingTypes)
            ->additional(['authorities' => $authorities]);
    }
}