<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class CreateWhatsAppCredentialsTemplate extends Command
{
    protected $signature = 'whatsapp:create-credentials-template
                            {--waba-id= : WhatsApp Business Account ID (defaults to WHATSAPP_BUSINESS_ACCOUNT_ID / config)}
                            {--name= : Override template name}
                            {--category=UTILITY : Template category (UTILITY or MARKETING)}
                            {--update : Update an existing REJECTED template on Meta}
                            {--check-only : Only check if the template already exists on Meta}';

    protected $description = 'Create or verify the employee onboarding UTILITY WhatsApp template on Meta Business Manager';

    public function handle(): int
    {
        $token = config('services.whatsapp.access_token');
        $wabaId = trim((string) ($this->option('waba-id') ?: config('services.whatsapp.waba_id')));
        $templateName = (string) ($this->option('name') ?: config('services.whatsapp.templates.employee_credentials', 'employee_onboarding_info'));
        $templateLang = (string) config('services.whatsapp.templates.employee_credentials_lang', 'en');
        $category = strtoupper(trim((string) $this->option('category'))) ?: 'UTILITY';

        if (! $token || ! $wabaId) {
            $this->error('WHATSAPP_ACCESS_TOKEN and WABA ID (--waba-id or WHATSAPP_BUSINESS_ACCOUNT_ID) are required.');

            return self::FAILURE;
        }

        $endpoint = "https://graph.facebook.com/v20.0/{$wabaId}/message_templates";

        $checkRes = Http::withToken($token)->timeout(15)->get($endpoint, [
            'name' => $templateName,
            'fields' => 'id,name,status,rejected_reason,language,category',
        ]);

        if (! $checkRes->successful()) {
            $this->error("Failed to query Meta templates ({$checkRes->status()}): ".$checkRes->body());

            return self::FAILURE;
        }

        $existing = collect($checkRes->json('data') ?? [])->firstWhere('name', $templateName);
        if ($existing && (! $this->option('update') || ($existing['status'] ?? '') !== 'REJECTED')) {
            $reason = $existing['rejected_reason'] ?? 'NONE';
            $this->info("Template '{$templateName}' exists (ID: {$existing['id']}): status={$existing['status']}, category={$existing['category']}, reason={$reason}");

            return self::SUCCESS;
        }

        if ($this->option('check-only')) {
            $this->warn("Template '{$templateName}' does not exist yet on WABA {$wabaId}.");

            return self::SUCCESS;
        }

        $components = [
            [
                'type' => 'HEADER',
                'format' => 'TEXT',
                'text' => 'Employee Onboarding',
            ],
            [
                'type' => 'BODY',
                'text' => "Hello {{1}},\n\nAn employee record has been assigned to you:\n{{2}}\n\nPlease login to app and update profile details\nTiwari Industries",
                'example' => [
                    'body_text' => [
                        ['Vikram Das', 'Emp Code: TIWARI-0001 | Contact: 9876543210 | Key: Sign@4829'],
                    ],
                ],
            ],
        ];

        if ($existing && ! empty($existing['id'])) {
            $res = Http::withToken($token)->timeout(15)->post("https://graph.facebook.com/v20.0/{$existing['id']}", [
                'category' => $category,
                'components' => $components,
            ]);
        } else {
            $res = Http::withToken($token)->timeout(15)->post($endpoint, [
                'name' => $templateName,
                'language' => $templateLang,
                'category' => $category,
                'components' => $components,
            ]);
        }

        if (! $res->successful()) {
            $this->error("Meta rejected template submission ({$res->status()}): ".$res->body());

            return self::FAILURE;
        }

        $statusRes = Http::withToken($token)->timeout(15)->get($endpoint, [
            'name' => $templateName,
            'fields' => 'id,name,status,rejected_reason,category',
        ]);
        $latest = collect($statusRes->json('data') ?? [])->firstWhere('name', $templateName);
        $this->info('Meta template status: '.json_encode($latest));

        return self::SUCCESS;
    }
}
