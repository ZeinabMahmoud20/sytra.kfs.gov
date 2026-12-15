<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VillageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->VILLAGE_ID,
            'name'       => trim($this->VILLAGE_NAME),
            'city_id'    => $this->CITY_ID,
            'local_unit' => $this->LOCAL_UNIT,
            'latitude'   => $this->Y_AXIS,
            'longitude'  => $this->X_AXIS,
            'city'       => new CityResource($this->whenLoaded('city')),
        ];
    }
}