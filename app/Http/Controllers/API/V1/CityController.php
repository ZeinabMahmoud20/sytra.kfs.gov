<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CityResource;
use App\Models\City;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CityController extends Controller
{
    //
    public function index(): AnonymousResourceCollection
    {
        // المدن عددها قليل، فلا حاجة للـ pagination
        return CityResource::collection(
            City::orderBy('CITY_NAME')->get()
        );
    }
}
