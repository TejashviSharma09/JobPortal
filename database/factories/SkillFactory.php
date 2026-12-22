<?php

namespace Database\Factories;

use App\Models\Skill;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Skill> */
class SkillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->word(),
            'slug' => 'skill-'.Str::uuid(),
        ];
    }
}