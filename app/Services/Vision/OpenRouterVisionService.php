<?php

namespace App\Services\Vision;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenRouterVisionService extends VisionServiceBase
{
    public function extractAadhaar($frontImage, $backImage = null): array
    {
        $images = [$this->encodeImage($frontImage)];
        if ($backImage) {
            $images[] = $this->encodeImage($backImage);
        }

        $content = $this->requestVisionContent(
            $this->buildAadhaarSystemPrompt(),
            'Extract Aadhaar details from the attached front (and optional back) Aadhaar card image(s). Return valid JSON only.',
            $images
        );

        return $this->parseAndNormalizeAadhaarResponse($content);
    }

    public function extractPan($panImage): array
    {
        $content = $this->requestVisionContent(
            $this->buildPanSystemPrompt(),
            'Extract PAN card number, name, and DOB from the attached Indian PAN card image. Return valid JSON only.',
            [$this->encodeImage($panImage)]
        );

        return $this->parseAndNormalizePanResponse($content);
    }

    protected function requestVisionContent(string $systemPrompt, string $userText, array $encodedImages): string
    {
        $apiKey = config('services.openrouter.key') ?: env('OPENROUTER_API_KEY');
        if (! $apiKey) {
            throw new \RuntimeException('OpenRouter API key is not configured (OPENROUTER_API_KEY).');
        }

        $configuredModel = $this->getSetting(
            'ai_scanner_openrouter_model',
            config('services.openrouter.model', 'google/gemini-3.8-flash')
        );
        $baseUrl = rtrim((string) config('services.openrouter.base_url', 'https://openrouter.ai/api/v1'), '/');

        $userContent = [
            ['type' => 'text', 'text' => $userText],
        ];
        foreach ($encodedImages as $img) {
            $userContent[] = [
                'type' => 'image_url',
                'image_url' => ['url' => $img['data_uri']],
            ];
        }

        $candidateModels = array_values(array_unique(array_filter([
            $configuredModel,
            'google/gemini-3.8-flash',
            'google/gemini-4-hydrogen',
            'google/gemini-3.7-flash',
        ])));

        $lastError = 'Vision OCR failed.';
        foreach ($candidateModels as $model) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'HTTP-Referer' => config('app.url', 'https://signageflow.local'),
                'X-Title' => config('app.name', 'SignageFlow').' KYC OCR',
                'Content-Type' => 'application/json',
            ])
                ->timeout(60)
                ->post($baseUrl.'/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userContent],
                    ],
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                ]);

            if ($response->successful()) {
                $content = (string) ($response->json('choices.0.message.content') ?? '');
                if ($content !== '') {
                    return $content;
                }
                $lastError = 'Empty response from OpenRouter Vision model.';

                continue;
            }

            $err = $response->json('error.message') ?? $response->body();
            $lastError = 'Vision OCR failed: '.$err;
            Log::warning("OpenRouter Vision failed for model {$model}", [
                'status' => $response->status(),
                'error' => $err,
            ]);

            if (! in_array($response->status(), [400, 404], true)) {
                break;
            }
        }

        Log::error('OpenRouter Vision error: '.$lastError);
        throw new \RuntimeException($lastError);
    }
}
