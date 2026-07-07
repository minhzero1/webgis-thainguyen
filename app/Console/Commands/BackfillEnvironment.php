<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Models\EnvironmentRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class BackfillEnvironment extends Command
{
    protected $signature = 'environment:backfill {days=30}';
    protected $description = 'Lấp đầy dữ liệu môi trường lịch sử qua Open-Meteo (miễn phí, không cần key)';

    public function handle(): int
    {
        $days = (int) $this->argument('days');
        $endDate = now()->subDay(); // hôm qua (hôm nay đã có từ fetch-daily)
        $startDate = now()->subDays($days);

        $locations = Location::all();

        if ($locations->isEmpty()) {
            $this->warn('Chưa có địa điểm nào. Hãy chạy seeder trước.');
            return self::FAILURE;
        }

        foreach ($locations as $location) {
            $this->info("Backfill cho: {$location->name} ({$startDate->toDateString()} -> {$endDate->toDateString()})");

            $weatherDaily = $this->fetchWeatherHistory($location, $startDate, $endDate);
            $aqiDaily = $this->fetchAqiHistory($location, $startDate, $endDate);

            if (!$weatherDaily) {
                $this->error("-> Không lấy được dữ liệu thời tiết cho {$location->name}, bỏ qua.");
                continue;
            }

            $dates = $weatherDaily['time'] ?? [];

            foreach ($dates as $i => $date) {
                EnvironmentRecord::updateOrCreate(
                    [
                        'location_id' => $location->id,
                        'record_date' => $date,
                    ],
                    [
                        'aqi' => $aqiDaily[$date] ?? null,
                        'temperature' => $weatherDaily['temperature_2m_mean'][$i] ?? null,
                        'humidity' => $weatherDaily['relative_humidity_2m_mean'][$i] ?? null,
                        'rainfall' => $weatherDaily['precipitation_sum'][$i] ?? 0,
                        'raw_response' => ['source' => 'open-meteo-backfill'],
                    ]
                );
            }

            $this->info("-> Đã lưu " . count($dates) . " ngày cho {$location->name}");
        }

        $this->info('Backfill hoàn tất.');
        return self::SUCCESS;
    }

    private function fetchWeatherHistory(Location $location, Carbon $start, Carbon $end): ?array
    {
        try {
            $response = Http::timeout(15)->get('https://archive-api.open-meteo.com/v1/archive', [
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'daily' => 'temperature_2m_mean,relative_humidity_2m_mean,precipitation_sum',
                'timezone' => 'Asia/Bangkok',
            ]);

            if (!$response->successful()) {
                Log::error("Open-Meteo weather archive lỗi cho {$location->name}: " . $response->body());
                return null;
            }

            return $response->json('daily');
        } catch (\Exception $e) {
            Log::error("Open-Meteo weather archive exception: " . $e->getMessage());
            return null;
        }
    }

    private function fetchAqiHistory(Location $location, Carbon $start, Carbon $end): array
    {
        try {
            $response = Http::timeout(15)->get('https://air-quality-api.open-meteo.com/v1/air-quality', [
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'hourly' => 'us_aqi',
                'timezone' => 'Asia/Bangkok',
            ]);

            if (!$response->successful()) {
                Log::error("Open-Meteo air quality lỗi cho {$location->name}: " . $response->body());
                return [];
            }

            $hourly = $response->json('hourly');
            if (!$hourly || empty($hourly['time'])) {
                return [];
            }

            // Gộp dữ liệu theo giờ thành trung bình theo ngày
            $dailyAqi = [];
            $tempByDate = [];

            foreach ($hourly['time'] as $i => $timeStr) {
                $date = substr($timeStr, 0, 10); // "2026-06-01T00:00" -> "2026-06-01"
                $value = $hourly['us_aqi'][$i] ?? null;
                if ($value !== null) {
                    $tempByDate[$date][] = $value;
                }
            }

            foreach ($tempByDate as $date => $values) {
                $dailyAqi[$date] = round(array_sum($values) / count($values));
            }

            return $dailyAqi;
        } catch (\Exception $e) {
            Log::error("Open-Meteo air quality exception: " . $e->getMessage());
            return [];
        }
    }
}