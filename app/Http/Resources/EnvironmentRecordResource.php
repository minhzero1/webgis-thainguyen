<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnvironmentRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'location_id' => $this->location_id,
            'location_name' => $this->location->name,
            'latitude' => $this->location->latitude,
            'longitude' => $this->location->longitude,
            'record_date' => $this->record_date->format('Y-m-d'),
            'aqi' => $this->aqi,
            'temperature' => $this->temperature,
            'humidity' => $this->humidity,
            'rainfall' => $this->rainfall,
        ];
    }
}