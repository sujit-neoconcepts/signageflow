<?php

namespace App\Services\Vision;

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use SignageFlow\Hrms\Support\IndianStates;

abstract class VisionServiceBase
{
    /**
     * Extract structured Aadhaar fields from front and optional back images.
     *
     * @param  UploadedFile|string  $frontImage
     * @param  UploadedFile|string|null  $backImage
     */
    abstract public function extractAadhaar($frontImage, $backImage = null): array;

    /**
     * Extract structured PAN fields from a PAN card image.
     *
     * @param  UploadedFile|string  $panImage
     */
    abstract public function extractPan($panImage): array;

    protected function getSetting(string $slug, ?string $default = null): ?string
    {
        try {
            $value = Setting::where('slug', $slug)->value('value');

            return ($value !== null && $value !== '') ? (string) $value : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    protected function encodeImage($image): array
    {
        if ($image instanceof UploadedFile) {
            $bytes = file_get_contents($image->getRealPath());
            $mime = $image->getMimeType() ?: 'image/jpeg';
        } elseif (is_string($image) && str_starts_with($image, 'data:image/')) {
            [$meta, $b64] = explode(',', $image, 2);
            preg_match('/data:(image\/[^;]+);/', $meta, $m);
            $mime = $m[1] ?? 'image/jpeg';

            return [
                'mime' => $mime,
                'raw_base64' => $b64,
                'data_uri' => $image,
            ];
        } elseif (is_string($image) && file_exists($image)) {
            $bytes = file_get_contents($image);
            $mime = mime_content_type($image) ?: 'image/jpeg';
        } else {
            throw new \InvalidArgumentException('Invalid image provided for Vision OCR.');
        }

        $b64 = base64_encode($bytes);

        return [
            'mime' => $mime,
            'raw_base64' => $b64,
            'data_uri' => "data:{$mime};base64,{$b64}",
        ];
    }

    protected function buildAadhaarSystemPrompt(): string
    {
        return <<<'PROMPT'
You are an expert Indian KYC document OCR parser. You are given front (and optionally back) images of an Indian Aadhaar card.
Extract ONLY what is clearly visible in the images and return strict JSON with these exact keys:
{
  "aadhaar_number": "12-digit string without spaces, or null if unreadable",
  "full_name": "Full name on card, or null",
  "dob": "YYYY-MM-DD, or null (if only YOB like 1995 is shown, return null or leave partial in raw)",
  "gender": "male | female | other | null",
  "address": {
    "address1": "Care-of / House / Street / Locality line, or null",
    "address2": "Landmark / Area / Post Office, or null",
    "city": "City / District / Town, or null",
    "state": "Full Indian state/UT name, or null",
    "postal_code": "6-digit PIN code, or null"
  },
  "confidence": "high | medium | low"
}
Rules:
- Never guess or invent digits of the 12-digit Aadhaar number. If any digit is obscured or blurry, set aadhaar_number to null.
- Strip spaces from aadhaar_number (e.g. "1234 5678 9012" -> "123456789012").
- Convert DD/MM/YYYY or DD-MM-YYYY date of birth to YYYY-MM-DD.
- Return valid JSON only, with no markdown fences or extra text.
PROMPT;
    }

    protected function buildPanSystemPrompt(): string
    {
        return <<<'PROMPT'
You are an expert Indian KYC document OCR parser. You are given an image of an Indian PAN card (Income Tax Department).
Extract ONLY what is clearly visible and return strict JSON with these exact keys:
{
  "pan_number": "10-character PAN uppercase (5 letters, 4 digits, 1 letter, e.g. ABCDE1234F), or null if unreadable",
  "full_name": "Cardholder name, or null",
  "dob": "YYYY-MM-DD, or null",
  "confidence": "high | medium | low"
}
Rules:
- Never guess characters of the PAN number. It must follow [A-Z]{5}[0-9]{4}[A-Z].
- Strip spaces and convert pan_number to uppercase.
- Convert DD/MM/YYYY or DD-MM-YYYY date of birth to YYYY-MM-DD.
- Return valid JSON only, with no markdown fences or extra text.
PROMPT;
    }

    protected function decodeVisionJson(string $rawContent): array
    {
        $clean = trim($rawContent);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $clean) ?? $clean;

        $decoded = json_decode($clean, true);
        if (! is_array($decoded)) {
            if (preg_match('/\{.*\}/s', $clean, $m)) {
                $decoded = json_decode($m[0], true);
            }
        }
        if (! is_array($decoded)) {
            throw new \RuntimeException('Vision model returned non-JSON output.');
        }

        return $decoded;
    }

    protected function parseAndNormalizePanResponse(string $rawContent): array
    {
        $decoded = $this->decodeVisionJson($rawContent);

        $rawPan = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($decoded['pan_number'] ?? '')));
        $validPan = preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $rawPan) ? $rawPan : null;

        $dob = trim((string) ($decoded['dob'] ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            $dob = null;
        }

        return [
            'pan_number' => $validPan,
            'full_name' => trim((string) ($decoded['full_name'] ?? '')) ?: null,
            'dob' => $dob,
            'confidence' => (string) ($decoded['confidence'] ?? 'medium'),
            'source' => 'vision_llm',
        ];
    }

    protected function parseAndNormalizeAadhaarResponse(string $rawContent): array
    {
        $decoded = $this->decodeVisionJson($rawContent);

        $digits = preg_replace('/\D/', '', (string) ($decoded['aadhaar_number'] ?? ''));
        $validAadhaar = (strlen($digits) === 12 && self::isValidVerhoeff($digits)) ? $digits : null;

        $gender = strtolower(trim((string) ($decoded['gender'] ?? '')));
        if (! in_array($gender, ['male', 'female', 'other'], true)) {
            $gender = null;
        }

        $dob = trim((string) ($decoded['dob'] ?? ''));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            $dob = null;
        }

        $addr = is_array($decoded['address'] ?? null) ? $decoded['address'] : [];
        $stateName = trim((string) ($addr['state'] ?? ''));
        $matchedState = null;
        if ($stateName !== '') {
            foreach (IndianStates::LIST as $st) {
                if (strcasecmp($st['name'], $stateName) === 0 || strcasecmp($st['alpha_code'], $stateName) === 0) {
                    $matchedState = $st['name'];
                    break;
                }
            }
            if (! $matchedState) {
                foreach (IndianStates::LIST as $st) {
                    if (stripos($stateName, $st['name']) !== false || stripos($st['name'], $stateName) !== false) {
                        $matchedState = $st['name'];
                        break;
                    }
                }
            }
        }

        $pin = preg_replace('/\D/', '', (string) ($addr['postal_code'] ?? ''));

        return [
            'aadhaar_number' => $validAadhaar,
            'full_name' => trim((string) ($decoded['full_name'] ?? '')) ?: null,
            'dob' => $dob,
            'gender' => $gender,
            'address' => [
                'address1' => trim((string) ($addr['address1'] ?? '')) ?: null,
                'address2' => trim((string) ($addr['address2'] ?? '')) ?: null,
                'city' => trim((string) ($addr['city'] ?? '')) ?: null,
                'state' => $matchedState ?: ($stateName ?: null),
                'postal_code' => strlen($pin) === 6 ? $pin : null,
                'country' => 'India',
            ],
            'confidence' => (string) ($decoded['confidence'] ?? 'medium'),
            'source' => 'vision_llm',
        ];
    }

    public static function isValidVerhoeff(string $num): bool
    {
        if (! preg_match('/^[2-9]\d{11}$/', $num)) {
            return false;
        }

        $d = [
            [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
            [1, 2, 3, 4, 0, 6, 7, 8, 9, 5],
            [2, 3, 4, 0, 1, 7, 8, 9, 5, 6],
            [3, 4, 0, 1, 2, 8, 9, 5, 6, 7],
            [4, 0, 1, 2, 3, 9, 5, 6, 7, 8],
            [5, 9, 8, 7, 6, 0, 4, 3, 2, 1],
            [6, 5, 9, 8, 7, 1, 0, 4, 3, 2],
            [7, 6, 5, 9, 8, 2, 1, 0, 4, 3],
            [8, 7, 6, 5, 9, 3, 2, 1, 0, 4],
            [9, 8, 7, 6, 5, 4, 3, 2, 1, 0],
        ];
        $p = [
            [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
            [1, 5, 7, 6, 2, 8, 3, 0, 9, 4],
            [5, 8, 0, 3, 7, 9, 6, 1, 4, 2],
            [8, 9, 1, 6, 0, 4, 3, 5, 2, 7],
            [9, 4, 5, 3, 1, 2, 6, 8, 7, 0],
            [4, 2, 8, 6, 5, 7, 3, 9, 0, 1],
            [2, 7, 9, 3, 8, 0, 6, 4, 1, 5],
            [7, 0, 4, 6, 9, 1, 3, 2, 5, 8],
        ];

        $c = 0;
        $rev = strrev($num);
        $len = strlen($rev);
        for ($i = 0; $i < $len; $i++) {
            $c = $d[$c][$p[$i % 8][(int) $rev[$i]]];
        }

        return $c === 0;
    }
}
