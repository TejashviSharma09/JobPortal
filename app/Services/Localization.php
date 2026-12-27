<?php

namespace App\Services;

use Carbon\CarbonInterface;
use DateTimeZone;

final class Localization
{
    public static function locales(): array
    {
        return config('localization.locales');
    }

    public static function validLocale(mixed $value): bool
    {
        return is_string($value) && array_key_exists($value, self::locales());
    }

    public static function validTimezone(mixed $value): bool
    {
        return is_string($value) && in_array($value, DateTimeZone::listIdentifiers(), true);
    }

    public static function defaultLocale(): string
    {
        $locale = config('localization.default_locale');
        return self::validLocale($locale) ? $locale : 'en';
    }

    public static function timezone(): string
    {
        // Request-local only; never change PHP's/default database timezone.
        $timezone = app()->bound('request') ? request()->attributes->get('display_timezone') : null;
        return self::validTimezone($timezone) ? $timezone : 'UTC';
    }

    public static function dateTime(?CarbonInterface $date, ?string $timezone = null): string
    {
        if (!$date) {
            return '—';
        }
        $zone = self::validTimezone($timezone) ? $timezone : self::timezone();
        $local = $date->avoidMutation()->setTimezone($zone)->locale(app()->getLocale());
        return $local->isoFormat('D MMM YYYY, HH:mm').' '.$local->format('P').' ('.$zone.')';
    }

    public static function month(?CarbonInterface $date): string
    {
        // Calendar-only education/work dates must never shift across timezones.
        return $date?->avoidMutation()->locale(app()->getLocale())->isoFormat('MMM YYYY') ?? '—';
    }

    public static function relative(?CarbonInterface $date): string
    {
        return $date?->avoidMutation()->locale(app()->getLocale())->diffForHumans() ?? '—';
    }

    public static function number(int|float|string $number, int $decimals = 0): string
    {
        // Deterministic grouping without making ext-intl a new deployment dependency.
        $formatted = number_format((float) $number, $decimals, '.', '');
        if (app()->getLocale() !== 'hi') {
            return number_format((float) $number, $decimals);
        }
        [$whole, $fraction] = array_pad(explode('.', $formatted, 2), 2, null);
        $sign = str_starts_with($whole, '-') ? '-' : '';
        $digits = ltrim($whole, '-');
        if (strlen($digits) > 3) {
            $tail = substr($digits, -3);
            $head = substr($digits, 0, -3);
            $head = strrev(implode(',', str_split(strrev($head), 2)));
            $digits = $head.','.$tail;
        }
        return $sign.$digits.($fraction !== null ? '.'.$fraction : '');
    }

    public static function money(string $currency, int|float|string $amount): string
    {
        // Preserve ISO currency identity (no exchange-rate conversion).
        return $currency.' '.self::number($amount, 2);
    }
}
