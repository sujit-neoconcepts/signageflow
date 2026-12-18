<?php

namespace App\Services\Vision;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;

class DocumentVisionService
{
    public function extractAadhaar($frontImage, $backImage = null): array
    {
        return $this->resolveService('Aadhaar')->extractAadhaar($frontImage, $backImage);
    }

    public function extractPan($panImage): array
    {
        return $this->resolveService('PAN')->extractPan($panImage);
    }

    protected function resolveService(string $docLabel): VisionServiceBase
    {
        $provider = 'openrouter';
        try {
            $dbProvider = Setting::where('slug', 'ai_scanner_provider')->value('value');
            if ($dbProvider) {
                $provider = strtolower(trim((string) $dbProvider));
            }
        } catch (\Throwable) {
            // Fall back to default provider if settings table is unavailable in unit tests
        }

        Log::info("[DocumentVisionService] Extracting {$docLabel} via Vision LLM", ['provider' => $provider]);

        return match ($provider) {
            'ollama' => app(OllamaVisionService::class),
            default => app(OpenRouterVisionService::class),
        };
    }
}
