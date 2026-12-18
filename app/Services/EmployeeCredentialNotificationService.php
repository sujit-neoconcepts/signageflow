<?php

namespace App\Services;

use App\Mail\MeideMail;
use App\Models\User;
use App\Support\IndianPhone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmployeeCredentialNotificationService
{
    public function sendCredentials(
        User $user,
        string $empCode,
        string $plainPassword,
        array $channels = ['email', 'whatsapp']
    ): array {
        $result = [
            'email' => null,
            'whatsapp' => null,
        ];

        $loginIdentifier = $user->phone ?: ($user->email ?: $empCode);
        $subject = "Welcome to SignageFlow — Your Login Details ({$empCode})";
        $bodyHtml = "Hello {$user->name},<br><br>"
            .'Your SignageFlow HRMS employee account has been created.<br><br>'
            ."<strong>Employee ID:</strong> {$empCode}<br>"
            .($user->email ? "<strong>Email:</strong> {$user->email}<br>" : '')
            .($user->phone ? "<strong>Mobile:</strong> {$user->phone}<br>" : '')
            ."<strong>Password:</strong> {$plainPassword}<br><br>"
            .'Please log in on the SignageFlow Mobile App using your Employee ID, Mobile Number, or Email to mark your attendance and complete your profile.';

        if (in_array('email', $channels, true) && ! empty($user->email)) {
            try {
                Mail::to($user->email)->send(new MeideMail([
                    'title' => $subject,
                    'subject' => $subject,
                    'body' => $bodyHtml,
                ]));
                $result['email'] = 'sent';
            } catch (\Throwable $e) {
                Log::error("Failed to send employee credential email to {$user->email}: ".$e->getMessage());
                $result['email'] = 'failed';
            }
        }

        if (in_array('whatsapp', $channels, true) && ! empty($user->phone)) {
            $result['whatsapp'] = $this->sendWhatsApp($user, $empCode, $loginIdentifier, $plainPassword);
        }

        return $result;
    }

    protected function sendWhatsApp(User $user, string $empCode, string $loginIdentifier, string $plainPassword): string
    {
        $phoneId = config('services.whatsapp.phone_number_id');
        $accessToken = config('services.whatsapp.access_token');

        if (! $phoneId || ! $accessToken) {
            Log::warning("WhatsApp Business API credentials missing; skipped credential dispatch for {$empCode}.");

            return 'skipped_not_configured';
        }

        $cleanPhone = IndianPhone::toWhatsAppE164($user->phone);
        if (! $cleanPhone) {
            Log::warning("Invalid 10-digit Indian phone for {$empCode}; skipped WhatsApp credential dispatch.");

            return 'skipped_invalid_phone';
        }

        $apiUrl = "https://graph.facebook.com/v20.0/{$phoneId}/messages";
        $templateName = config('services.whatsapp.templates.employee_credentials', 'employee_onboarding_info');
        $templateLang = config('services.whatsapp.templates.employee_credentials_lang', 'en');
        $useTemplate = (bool) config('services.whatsapp.use_credentials_template', true);

        try {
            if ($useTemplate && $templateName) {
                $onboardingSummary = "Emp Code: {$empCode} | Contact: {$loginIdentifier} | Key: {$plainPassword}";

                $templatePayload = [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $cleanPhone,
                    'type' => 'template',
                    'template' => [
                        'name' => $templateName,
                        'language' => ['code' => $templateLang],
                        'components' => [
                            [
                                'type' => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $this->sanitizeParam($user->name, 100)],
                                    ['type' => 'text', 'text' => $this->sanitizeParam($onboardingSummary, 500)],
                                ],
                            ],
                        ],
                    ],
                ];

                $response = Http::withToken($accessToken)->timeout(15)->post($apiUrl, $templatePayload);

                if ($response->successful()) {
                    Log::info("WhatsApp credentials template '{$templateName}' sent to {$cleanPhone} for {$empCode}.", [
                        'message_id' => $response->json('messages.0.id'),
                    ]);

                    return 'sent';
                }

                Log::error("WhatsApp credentials template '{$templateName}' failed for {$empCode} ({$cleanPhone}): {$response->status()} {$response->body()}");

                return 'failed_template';
            }

            $textBody = "*Welcome to SignageFlow*\n\n"
                ."Hello {$user->name},\n"
                ."Your employee login is ready:\n"
                ."• *Emp ID:* {$empCode}\n"
                ."• *Login:* {$loginIdentifier}\n"
                ."• *Password:* {$plainPassword}\n\n"
                .'Please sign in on the SignageFlow mobile app to mark attendance and complete your profile.';

            $textPayload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $cleanPhone,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $textBody,
                ],
            ];

            $response = Http::withToken($accessToken)->timeout(15)->post($apiUrl, $textPayload);

            if ($response->successful()) {
                Log::info("WhatsApp credentials text sent to {$cleanPhone} for {$empCode}.", [
                    'message_id' => $response->json('messages.0.id'),
                ]);

                return 'sent';
            }

            Log::error("WhatsApp credential dispatch failed for {$empCode}: {$response->status()} {$response->body()}");

            return 'failed';
        } catch (\Throwable $e) {
            Log::error("WhatsApp credential dispatch error for {$empCode}: ".$e->getMessage());

            return 'failed';
        }
    }

    protected function sanitizeParam(string $value, int $maxLength = 100): string
    {
        $clean = str_replace(["\r", "\n", "\t"], ' ', $value);
        $clean = preg_replace('/\s{2,}/', ' ', trim($clean)) ?? trim($clean);

        return substr($clean !== '' ? $clean : '-', 0, $maxLength);
    }
}
