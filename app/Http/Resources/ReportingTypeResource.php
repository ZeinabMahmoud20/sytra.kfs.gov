<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportingTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->REPORT_ID ,
            'authority'   => $this->AUTHORITY,
            'report_sort' => $this->REPORT_SORT,
            // أضف باقي الأعمدة
        ];
    }
}