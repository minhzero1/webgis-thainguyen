<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Models\EnvironmentRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FetchDailyEnvironment extends Command
{
    protected $signature = 'environment:fetch-daily';
    protected $description = 'Lấy dữ liệu AQI, nhiệt độ, độ ẩm, lượng mưa cho tất cả địa điểm và lưu vào DB';

    public function handle(): int
    {
        $locations = Location::all();

        if ($locations->isEmpty()) {
            $this->warn('Chưa có địa điểm nào trong bảng locations. Hãy chạy seeder trước.');
            return self::FAILURE;
        }

        foreach ($locations as $location) {
            $this->info("Đang lấy dữ liệu cho: {$location->name}");

            $aqiData = $this->fetchAqi($location);
            $weatherData = $this->fetchWeather($location);

            EnvironmentRecord::updateOrCreate(
                [
                    'location_id' => $location->id,
                    'record_date' => now()->toDateString(),
                ],
                [
                    'aqi' => $aqiData['aqi'] ?? null,
                    'temperature' => $weatherData['temperature'] ?? null,
                    'humidity' => $weatherData['humidity'] ?? null,
                    'rainfall' => $weatherData['rainfall'] ?? 0,
                    'raw_response' => [
                        'aqi_raw' => $aqiData['raw'] ?? null,
                        'weather_raw' => $weatherData['raw'] ?? null,
                    ],
                ]
            );

            $this->info("-> Đã lưu: AQI={$aqiData['aqi']}, Nhiệt độ={$weatherData['temperature']}, Độ ẩm={$weatherData['humidity']}, Mưa={$weatherData['rainfall']}");
        }

        $this->info('Hoàn tất cập nhật dữ liệu môi trường cho ' . $locations->count() . ' địa điểm.');
        return self::SUCCESS;
    }

    private function fetchAqi(Location $location): array
    {
        $token = config('services.aqicn.key');
        $url = "https://api.waqi.info/feed/geo:{$location->latitude};{$location->longitude}/";

        try {
            $response = Http::timeout(10)->get($url, ['token' => $token]);
            $json = $response->json();

            if (($json['status'] ?? null) !== 'ok') {
                Log::error("AQICN lỗi cho {$location->name}: " . json_encode($json));
                return ['aqi' => null, 'raw' => $json];
            }

            return [
                'aqi' => $json['data']['aqi'] ?? null,
                'raw' => $json,
            ];
        } catch (\Exception $e) {
            Log::error("AQICN exception cho {$location->name}: " . $e->getMessage());
            return ['aqi' => null, 'raw' => null];
        }
    }

    private function fetchWeather(Location $location): array
    {
        $key = config('services.openweather.key');
        $url = "https://api.openweathermap.org/data/2.5/weather";

        try {
            $response = Http::timeout(10)->get($url, [
                'lat' => $location->latitude,
                'lon' => $location->longitude,
                'appid' => $key,
                'units' => 'metric',
            ]);

            $json = $response->json();

            if (!$response->successful()) {
                Log::error("OpenWeatherMap lỗi cho {$location->name}: " . json_encode($json));
                return ['temperature' => null, 'humidity' => null, 'rainfall' => 0, 'raw' => $json];
            }

            $rainfall = $json['rain']['1h'] ?? $json['rain']['3h'] ?? 0;

            return [
                'temperature' => $json['main']['temp'] ?? null,
                'humidity' => $json['main']['humidity'] ?? null,
                'rainfall' => $rainfall,
                'raw' => $json,
            ];
        } catch (\Exception $e) {
            Log::error("OpenWeatherMap exception cho {$location->name}: " . $e->getMessage());
            return ['temperature' => null, 'humidity' => null, 'rainfall' => 0, 'raw' => null];
        }
    }
}