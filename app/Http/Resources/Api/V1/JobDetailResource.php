<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;

class JobDetailResource extends JobResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'description' => $this->description,
            'skills' => $this->skills->map(fn ($skill) => [
                'id' => $skill->id,
                'name' => $skill->name,
            ])->values()->all(),
        ];
    }
}
