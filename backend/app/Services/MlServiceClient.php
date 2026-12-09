<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class MlServiceClient
{
    private string $baseUrl;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.ml_service.url', 'http://127.0.0.1:5001'), '/');
        $this->timeout = (int) config('services.ml_service.timeout', 15);
    }

    public function health(): array
    {
        $resp = Http::timeout($this->timeout)->get("{$this->baseUrl}/api/health");
        return $resp->json() ?? ['status' => 'unreachable'];
    }

    public function predictDisease(array $symptoms, ?array $medicalHistory = null): array
    {
        $resp = Http::timeout($this->timeout)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/predict-disease", [
                'symptoms' => $symptoms,
                'medical_history' => $medicalHistory,
            ]);

        if ($resp->status() === 422) {
            return [
                '_validation_error' => true,
                'status' => 422,
                'body' => $resp->json(),
            ];
        }

        if (! $resp->successful()) {
            throw new RuntimeException('Local Flask ML service error: ' . ($resp->json('error') ?? $resp->body()));
        }

        return $resp->json();
    }

    public function analyzeRisk(array $payload): array
    {
        $resp = Http::timeout($this->timeout)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/analyze-risk", $payload);

        if (! $resp->successful()) {
            throw new RuntimeException('ML risk analysis service unavailable.');
        }

        return $resp->json();
    }

    public function recommendSpecialist(array $payload): array
    {
        $resp = Http::timeout($this->timeout)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/recommend-specialist", $payload);

        if (! $resp->successful()) {
            throw new RuntimeException('Specialist recommendation service unavailable.');
        }

        return $resp->json();
    }

    public function generateSummary(array $payload): array
    {
        $resp = Http::timeout($this->timeout)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/generate-summary", $payload);

        if (! $resp->successful()) {
            throw new RuntimeException('Health summary service unavailable.');
        }

        return $resp->json();
    }

    public function explainInstructions(string $instructions, ?string $title = null, ?string $followUpDate = null): array
    {
        $resp = Http::timeout($this->timeout)
            ->acceptJson()
            ->post("{$this->baseUrl}/api/explain-instructions", [
                'instructions' => $instructions,
                'title' => $title,
                'follow_up_date' => $followUpDate,
            ]);

        if (! $resp->successful()) {
            throw new RuntimeException('Instruction explainer service unavailable.');
        }

        return $resp->json();
    }

    public function extractPdfText(string $filePath, string $originalName): ?string
    {
        try {
            $resp = Http::timeout($this->timeout)
                ->attach('file', file_get_contents($filePath), $originalName)
                ->post("{$this->baseUrl}/api/extract-report-text");

            if ($resp->successful()) {
                return $resp->json('extracted_text');
            }
        } catch (\Throwable $e) {
            // Non-blocking optional local extraction
        }

        return null;
    }
}
