<?php

namespace App\Services\Vision;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaVisionService extends VisionServiceBase
{
    public function extractAadhaar($frontImage, $backImage = null): array
    {
        $images = [$this->encodeImage($frontImage)['raw_base64']];
        if ($backImage) {
            $images[] = $this->encodeImage($backImage)['raw_base64'];
        }

        $content = $this->requestVisionContent(
            $this->buildAadhaarSystemPrompt(),
            'Extract Aadhaar details from the attached Aadhaar card image(s). Return valid JSON only. /no_think',
            $images
        );

        return $this->parseAndNormalizeAadhaarResponse($content);
    }

    public function extractPan($panImage): array
    {
        $content = $this->requestVisionContent(
            $this->buildPanSystemPrompt(),
            'Extract PAN card number, name, and DOB from the attached PAN card image. Return valid JSON only. /no_think',
            [$this->encodeImage($panImage)['raw_base64']]
        );

        return $this->parseAndNormalizePanResponse($content);
    }

    protected function requestVisionContent(string $systemPrompt, string $userText, array $rawBase64Images): string
    {
        $rawBaseUrl = config('services.ollama.base_url') ?: env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434');
        $cleanBaseUrl = rtrim((string) preg_replace('/(\\/v1|\\/api)$/', '', rtrim($rawBaseUrl, '/')), '/');
        $model = $this->getSetting('ai_scanner_ollama_model', config('services.ollama.model', 'llama3.2-vision'));
        $numCtx = (int) env('OLLAMA_NUM_CTX', 16384);

        $response = Http::timeout(180)->post($cleanBaseUrl.'/api/chat', [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                [
                    'role' => 'user',
                    'content' => $userText,
                    'images' => $rawBase64Images,
                ],
            ],
            'stream' => false,
            'format' => 'json',
            'options' => [
                'temperature' => 0.1,
                'num_ctx' => $numCtx,
            ],
        ]);

        if (! $response->successful()) {
            Log::error('Ollama Vision error', ['status' => $response->status(), 'body' => $response->body()]);
            throw new \RuntimeException('Ollama Vision OCR failed with status '.$response->status());
        }

        $content = (string) ($response->json('message.content') ?? '');
        if ($content === '') {
            throw new \RuntimeException('Empty response from Ollama Vision model.');
        }

        return $content;
    }
}
