<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EnvironmentRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'location_id', 'record_date', 'aqi',
        'temperature', 'humidity', 'rainfall', 'raw_response',
    ];

    protected $casts = [
        'record_date' => 'date',
        'raw_response' => 'array',
    ];

    public function location()
    {
        return $this->belongsTo(Location::class);
    }
}