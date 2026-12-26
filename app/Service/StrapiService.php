<?php

namespace App\Service;

use Illuminate\Support\Facades\Http;

final readonly class StrapiService
{
    protected string $baseUrl;
    protected string $token;

    public function __construct()
    {
        $this->baseUrl = config('services.strapi.url');
        $this->token = config('services.strapi.token');
    }

    /**
     * Create Strapi Resource
     * @param string $collection
     * @param array $data
     * @return array
     */
    public function createNews(array $data): array
    {
        $multipart = [
            [
                'name' => 'data',
                'contents' => json_encode($data)
            ]
        ];

        // Attach image file if present
        if ($data['imgUrl'] ?? '') {
            $multipart[] = [
                'name' => "files.image",
                'contents' => fopen($data['imgUrl'], 'r')
            ];
        }

        $response = Http::withToken($this->token)
            ->asMultipart()
            ->post("{$this->baseUrl}/news", $multipart);

        if (!$response->successful()) {
            throw new \Exception($response->body());
        }

        return $response->json();
    }

    /**
     * Deletes one news item. False if there is no such item.
     */
    public function deleteNews(int $id): bool
    {
        $http = Http::withToken($this->token);
        $found = $http->get("{$this->baseUrl}/news/$id", ['populate' => '*']);
        if ($found->status() === 404) {
            return false;
        }
        $item = $found->throw()->json();
        $item = $item['data'] ?? $item;
        $http->delete("{$this->baseUrl}/news/$id")->throw();

        // The aggregator uploads a picture per item. Others may be used elsewhere, so they stay.
        $imageId = $item['image']['id'] ?? null;
        if ($imageId && str_starts_with($item['slug'] ?? '', 'ai-')) {
            $http->delete("{$this->baseUrl}/upload/files/$imageId");
        }

        return true;
    }

    /**
     * Delete Resources by filters
     * @param array $filters
     * @return void
     */
    public function deleteNewsByVendor(string $vendor): void
    {
        do {
            $query = http_build_query([
                'filters' => [
                    'slug' => [
                        '$startsWith' => "$vendor-"
                    ],
                ],
                'fields[0]' => 'id',
                'populate' => '*',
                'pagination[pageSize]' => 100,
            ]);

            $response = Http::withToken($this->token)
                ->get("{$this->baseUrl}/news?$query");

            $data = $response->json()['data'] ?? [];

            foreach ($data as $item) {
                $id = $item['id'];
                $mediaId = $item['image']['id'] ?? '';

                $deleteResponse = Http::withToken($this->token)
                    ->delete("{$this->baseUrl}/news/$id");

                if (!$deleteResponse->successful()) {
                    throw new \Exception($deleteResponse->body());
                }

                if ($mediaId) {
                    Http::withToken($this->token)
                        ->delete("{$this->baseUrl}/upload/files/$mediaId");
                }
            }
        } while (count($data) > 0);
    }
}
