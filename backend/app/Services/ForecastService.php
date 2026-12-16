<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class ForecastService
{
    private string $baseUrl;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.ml.url'), '/');
        $this->timeout = (int) config('services.ml.timeout');
    }

    /** Sales forecast for the next 7 days */
    public function forecast(int $productId): array
    {
        return $this->get("/forecast/{$productId}");
    }

    /** How many units should be ordered? */
    public function orderSuggestion(int $productId, float $currentStock): array
    {
        return $this->get("/order-suggestion/{$productId}", [
            'current_stock' => $currentStock,
        ]);
    }

    /** How much will go to waste? */
    public function wasteRisk(int $productId, float $currentStock, int $shelfLifeDays): array
    {
        return $this->get("/waste-risk/{$productId}", [
            'current_stock' => $currentStock,
            'shelf_life_days' => $shelfLifeDays,
        ]);
    }

    /** Sends a request to the Python service; returns ['error' => '...'] on failure */
    private function get(string $path, array $query = []): array
    {
        try {
            $response = Http::timeout($this->timeout)->get($this->baseUrl . $path, $query);
        } catch (ConnectionException $e) {
            return ['error' => 'Could not connect to the forecast service. Is the Python service running?'];
        }

        if ($response->failed()) {
            return ['error' => $response->json('detail') ?? 'The forecast service returned an error (code ' . $response->status() . ').'];
        }

        return $response->json();
    }
}