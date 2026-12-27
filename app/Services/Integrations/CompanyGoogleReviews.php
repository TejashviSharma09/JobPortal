<?php
namespace App\Services\Integrations;

use App\Models\Company;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class CompanyGoogleReviews
{
    public function fetch(Company $company): ?array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(2)->timeout(5)->withoutRedirecting()
                ->withHeaders(['X-Goog-Api-Key' => config('google_maps.places_key'),
                    'X-Goog-FieldMask' => 'id,rating,userRatingCount,reviews,googleMapsUri,attributions'])
                ->get('https://places.googleapis.com/v1/places/'.rawurlencode($company->google_place_id));
        } catch (ConnectionException) { return null; }
        if (!$response->ok() || $response->json('id') !== $company->google_place_id) return null;
        $data = $response->json();
        // Only render vetted fields and HTTPS links. No persistence or indexing
        // of Google reviews or ratings; they are fetched on explicit interaction.
        $links = fn ($value) => is_string($value) && filter_var($value, FILTER_VALIDATE_URL)
            && parse_url($value, PHP_URL_SCHEME) === 'https' ? $value : null;
        $reviews = [];
        foreach (array_slice(is_array($data['reviews'] ?? null) ? $data['reviews'] : [], 0, 5) as $review) {
            if (!is_array($review) || !is_string(data_get($review, 'authorAttribution.displayName'))) continue;
            $reviews[] = [
                'author' => data_get($review, 'authorAttribution.displayName'),
                'author_url' => $links(data_get($review, 'authorAttribution.uri')),
                'rating' => is_numeric($review['rating'] ?? null) ? $review['rating'] : null,
                'text' => is_string(data_get($review, 'text.text')) ? data_get($review, 'text.text') : '',
                'time' => is_string($review['relativePublishTimeDescription'] ?? null) ? $review['relativePublishTimeDescription'] : '',
                'visit' => is_int(data_get($review, 'visitDate.year')) && is_int(data_get($review, 'visitDate.month')) ? sprintf('%04d-%02d', data_get($review, 'visitDate.year'), data_get($review, 'visitDate.month')) : null,
                'url' => $links($review['googleMapsUri'] ?? null),
            ];
        }
        $attributions = [];
        foreach (is_array($data['attributions'] ?? null) ? $data['attributions'] : [] as $item) {
            if (is_string($item['provider'] ?? null)) $attributions[] = ['name' => $item['provider'], 'url' => $links($item['providerUri'] ?? null)];
        }
        return ['rating' => is_numeric($data['rating'] ?? null) ? $data['rating'] : null,
            'count' => is_int($data['userRatingCount'] ?? null) ? $data['userRatingCount'] : null,
            'reviews' => $reviews, 'attributions' => $attributions, 'url' => $links($data['googleMapsUri'] ?? null)];
    }
}
