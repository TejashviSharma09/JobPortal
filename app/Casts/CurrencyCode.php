<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CurrencyCode implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->normalize($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $this->normalize($value);
    }

    private function normalize(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value) || preg_match('/^[A-Za-z]{3}$/D', trim($value)) !== 1) {
            throw new InvalidArgumentException('Currency must be a three-letter code.');
        }

        // Shape validation only; use an ISO 4217 allowlist at the input boundary.
        return strtoupper(trim($value));
    }
}
