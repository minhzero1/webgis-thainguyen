<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
{
    Schema::create('environment_records', function (Blueprint $table) {
        $table->id();
        $table->foreignId('location_id')->constrained()->onDelete('cascade');
        $table->date('record_date');
        $table->integer('aqi')->nullable();
        $table->decimal('temperature', 5, 2)->nullable();
        $table->decimal('humidity', 5, 2)->nullable();
        $table->decimal('rainfall', 6, 2)->nullable()->default(0);
        $table->json('raw_response')->nullable();
        $table->timestamps();

        $table->unique(['location_id', 'record_date']);
    });
}

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('environment_records');
    }
};
