<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Location> */
class LocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'country_code' => 'IN',
            'region' => 'Synthetic',
            'city' => 'City-'.Str::uuid(),
        ];
    }
}