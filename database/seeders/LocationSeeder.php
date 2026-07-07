<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Location;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $locations = [
            ['name' => 'Trung tâm TP Thái Nguyên', 'latitude' => 21.5942, 'longitude' => 105.8481],
            ['name' => 'Đại học Thái Nguyên', 'latitude' => 21.5794, 'longitude' => 105.8320],
            ['name' => 'KCN Sông Công', 'latitude' => 21.4667, 'longitude' => 105.8333],
            ['name' => 'Khu vực Gang Thép', 'latitude' => 21.5500, 'longitude' => 105.8600],
        ];

        foreach ($locations as $location) {
            Location::updateOrCreate(
                ['name' => $location['name']],
                $location
            );
        }
    }
}