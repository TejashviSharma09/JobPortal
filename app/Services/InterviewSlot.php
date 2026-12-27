<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

final readonly class InterviewSlot
{
    private function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $timezone,
        public string $location,
    ) {}

    public static function from(array $data): self
    {
        // Offset is explicit, so ambiguous DST wall times are never silently guessed.
        $input = $data['starts_at'];
        $zone = new DateTimeZone($data['timezone']);
        $local = DateTimeImmutable::createFromFormat('!Y-m-d\TH:iP', $input);
        if (!$local || $local->format('Y-m-d\TH:iP') !== $input
            || $local->setTimezone($zone)->format('Y-m-d\TH:iP') !== $input) {
            throw ValidationException::withMessages(['starts_at' => __('Enter a valid local timestamp with the offset for the selected timezone.')]);
        }
        $start = CarbonImmutable::instance($local)->utc();
        $end = $start->addMinutes((int) $data['duration']);
        $slot = new self($start, $end, $data['timezone'], $data['location']);
        $slot->validateFuture();

        return $slot;
    }

    public function validateFuture(): void
    {
        if ($this->start->lte(now()) || $this->start->gt(now()->addYear())) {
            throw ValidationException::withMessages(['starts_at' => __('Choose a future start within the next year.')]);
        }
    }

    public function attributes(): array
    {
        return [
            'starts_at' => $this->start, 'ends_at' => $this->end,
            'timezone' => $this->timezone, 'location' => $this->location,
            'reminder_due_at' => $this->start->subDay(), 'reminded_at' => null,
        ];
    }
}
