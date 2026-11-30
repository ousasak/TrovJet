<?php

namespace App\Integrations\Storage;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class CloudinaryService
{
    /**
     * Upload a local image file to Cloudinary using signed upload API.
     */
    public function uploadImage(string $filePath, string $publicId): string
    {
        $credentials = $this->resolveCredentials();
        $timestamp = time();

        $params = [
            'overwrite' => 'true',
            'public_id' => $publicId,
            'timestamp' => (string) $timestamp,
        ];

        ksort($params);
        $toSign = collect($params)
            ->map(static fn (string $val, string $key): string => "{$key}={$val}")
            ->implode('&');
        $signature = sha1($toSign.$credentials['api_secret']);

        $endpoint = "https://api.cloudinary.com/v1_1/{$credentials['cloud_name']}/image/upload";
        $stream = fopen($filePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException("Unable to read image file at {$filePath}");
        }

        try {
            $response = Http::attach('file', $stream, basename($filePath))
                ->post($endpoint, [
                    'api_key' => $credentials['api_key'],
                    'overwrite' => 'true',
                    'public_id' => $publicId,
                    'timestamp' => $timestamp,
                    'signature' => $signature,
                ]);
        } finally {
            fclose($stream);
        }

        if ($response->failed()) {
            throw new RuntimeException('Cloudinary upload failed: '.$response->body());
        }

        $secureUrl = $response->json('secure_url');

        if (! is_string($secureUrl) || $secureUrl === '') {
            throw new RuntimeException('Cloudinary response did not include secure_url.');
        }

        return $secureUrl;
    }

    /**
     * @return array{cloud_name: string, api_key: string, api_secret: string}
     */
    private function resolveCredentials(): array
    {
        $url = config('trovjet.cloudinary.url');

        if (is_string($url) && $url !== '') {
            $parsed = parse_url($url);

            if (is_array($parsed) && isset($parsed['host'], $parsed['user'], $parsed['pass'])) {
                return [
                    'cloud_name' => $parsed['host'],
                    'api_key' => $parsed['user'],
                    'api_secret' => $parsed['pass'],
                ];
            }
        }

        $cloudName = (string) config('trovjet.cloudinary.cloud_name', '');
        $apiKey = (string) config('trovjet.cloudinary.api_key', '');
        $apiSecret = (string) config('trovjet.cloudinary.api_secret', '');

        if ($cloudName === '' || $apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('Set CLOUDINARY_URL or CLOUDINARY_CLOUD_NAME/API_KEY/API_SECRET before uploading.');
        }

        return [
            'cloud_name' => $cloudName,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
        ];
    }
}
