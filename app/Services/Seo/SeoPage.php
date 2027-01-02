<?php

namespace App\Services\Seo;

final readonly class SeoPage
{
    public function __construct(
        public string $title,
        public string $description,
        public ?string $canonical,
        public string $robots,
        public string $locale = 'en',
        public array $alternates = [],
        public array $structuredData = [],
        public int $status = 200,
    ) {}

    public function toArray(): array
    {
        return [
            'title' => $this->title, 'description' => $this->description,
            'canonical' => $this->canonical, 'robots' => $this->robots,
            'locale' => $this->locale, 'alternates' => (object) $this->alternates,
            'structured_data' => $this->structuredData, 'status' => $this->status,
        ];
    }
}
