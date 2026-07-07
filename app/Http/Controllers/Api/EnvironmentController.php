<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentRecordResource;
use App\Models\EnvironmentRecord;
use App\Models\Location;
use Illuminate\Http\Request;

class EnvironmentController extends Controller
{
    // GET /api/locations
    public function locations()
    {
        return Location::select('id', 'name', 'latitude', 'longitude')->get();
    }

    // GET /api/environment/latest
    public function latest()
    {
        $latestPerLocation = EnvironmentRecord::with('location')
            ->whereIn('id', function ($query) {
                $query->selectRaw('MAX(id)')
                    ->from('environment_records')
                    ->groupBy('location_id');
            })
            ->get();

        return EnvironmentRecordResource::collection($latestPerLocation);
    }

    // GET /api/environment?date=YYYY-MM-DD
    public function byDate(Request $request)
    {
        $date = $request->query('date', now()->toDateString());

        $records = EnvironmentRecord::with('location')
            ->whereDate('record_date', $date)
            ->get();

        return EnvironmentRecordResource::collection($records);
    }

    // GET /api/environment/history?location_id=1&days=7
    public function history(Request $request)
    {
        $request->validate([
            'location_id' => 'required|exists:locations,id',
            'days' => 'nullable|integer|min:1|max:90',
        ]);

        $days = $request->query('days', 7);

        $records = EnvironmentRecord::with('location')
            ->where('location_id', $request->query('location_id'))
            ->where('record_date', '>=', now()->subDays($days)->toDateString())
            ->orderBy('record_date', 'asc')
            ->get();

        return EnvironmentRecordResource::collection($records);
    }
    // GET /api/query/point?lat=...&lng=...
    public function queryPoint(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $lat = $request->query('lat');
        $lng = $request->query('lng');

        $aqi = $this->fetchLiveAqi($lat, $lng);
        $weather = $this->fetchLiveWeather($lat, $lng);

        return response()->json([
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
            'record_date' => now()->toDateString(),
            'aqi' => $aqi,
            'temperature' => $weather['temperature'] ?? null,
            'humidity' => $weather['humidity'] ?? null,
            'rainfall' => $weather['rainfall'] ?? 0,
        ]);
    }

    // GET /api/query/history?lat=...&lng=...&days=7
    public function queryHistory(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'days' => 'nullable|integer|min:1|max:90',
        ]);

        $lat = $request->query('lat');
        $lng = $request->query('lng');
        $days = $request->query('days', 7);

        $start = now()->subDays($days);
        $end = now()->subDay();

        $weatherDaily = \Illuminate\Support\Facades\Http::timeout(15)
            ->get('https://archive-api.open-meteo.com/v1/archive', [
                'latitude' => $lat,
                'longitude' => $lng,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'daily' => 'temperature_2m_mean,relative_humidity_2m_mean,precipitation_sum',
                'timezone' => 'Asia/Bangkok',
            ])->json('daily');

        $aqiResponse = \Illuminate\Support\Facades\Http::timeout(15)
            ->get('https://air-quality-api.open-meteo.com/v1/air-quality', [
                'latitude' => $lat,
                'longitude' => $lng,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'hourly' => 'us_aqi',
                'timezone' => 'Asia/Bangkok',
            ])->json('hourly');

        $dailyAqi = [];
        if ($aqiResponse && !empty($aqiResponse['time'])) {
            $grouped = [];
            foreach ($aqiResponse['time'] as $i => $timeStr) {
                $date = substr($timeStr, 0, 10);
                if (isset($aqiResponse['us_aqi'][$i])) {
                    $grouped[$date][] = $aqiResponse['us_aqi'][$i];
                }
            }
            foreach ($grouped as $date => $values) {
                $dailyAqi[$date] = round(array_sum($values) / count($values));
            }
        }

        $result = [];
        if ($weatherDaily && !empty($weatherDaily['time'])) {
            foreach ($weatherDaily['time'] as $i => $date) {
                $result[] = [
                    'record_date' => $date,
                    'aqi' => $dailyAqi[$date] ?? null,
                    'temperature' => $weatherDaily['temperature_2m_mean'][$i] ?? null,
                    'humidity' => $weatherDaily['relative_humidity_2m_mean'][$i] ?? null,
                    'rainfall' => $weatherDaily['precipitation_sum'][$i] ?? 0,
                ];
            }
        }

        return response()->json(['data' => $result]);
    }

    private function fetchLiveAqi($lat, $lng)
    {
        $token = config('services.aqicn.key');
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->get("https://api.waqi.info/feed/geo:{$lat};{$lng}/", ['token' => $token]);
            $json = $response->json();
            return $json['data']['aqi'] ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }

    private function fetchLiveWeather($lat, $lng)
    {
        $key = config('services.openweather.key');
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->get("https://api.openweathermap.org/data/2.5/weather", [
                    'lat' => $lat, 'lon' => $lng, 'appid' => $key, 'units' => 'metric',
                ]);
            $json = $response->json();
            return [
                'temperature' => $json['main']['temp'] ?? null,
                'humidity' => $json['main']['humidity'] ?? null,
                'rainfall' => $json['rain']['1h'] ?? $json['rain']['3h'] ?? 0,
            ];
        } catch (\Exception $e) {
            return ['temperature' => null, 'humidity' => null, 'rainfall' => 0];
        }
    }
}