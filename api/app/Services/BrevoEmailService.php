<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BrevoEmailService
{
    private const API_BASE_URL = 'https://api.brevo.com/v3';

    public function __construct(
        private readonly IntegrationCredentialService $credentials,
    ) {}

    public function sendVerificationEmail(User $user, MailMessage $message): void
    {
        if (! $this->credentials->brevoEmailConfigured()) {
            throw new RuntimeException('Brevo email settings are incomplete.');
        }

        $lines = [...$message->introLines, ...$message->outroLines];
        $html = '<!doctype html><html><body>';
        foreach ($message->introLines as $line) {
            $html .= '<p>'.$this->escape((string) $line).'</p>';
        }
        if ($message->actionText && $message->actionUrl) {
            $html .= '<p><a href="'.$this->escape($message->actionUrl).'">'.$this->escape($message->actionText).'</a></p>';
            $lines[] = $message->actionText.': '.$message->actionUrl;
        }
        foreach ($message->outroLines as $line) {
            $html .= '<p>'.$this->escape((string) $line).'</p>';
        }
        $html .= '</body></html>';

        try {
            $response = $this->request()
                ->post(self::API_BASE_URL.'/smtp/email', [
                    'sender' => [
                        'name' => $this->credentials->brevoSenderName(),
                        'email' => $this->credentials->brevoSenderEmail(),
                    ],
                    'to' => [[
                        'email' => $user->getEmailForVerification(),
                        'name' => $user->name,
                    ]],
                    'subject' => $message->subject,
                    'htmlContent' => $html,
                    'textContent' => implode("\n\n", array_map('strval', $lines)),
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Brevo could not be reached to send the verification email.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Brevo rejected the verification email request (HTTP '.$response->status().').');
        }
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->credentials->brevoEmailConfigured()) {
            return [
                'success' => false,
                'message' => 'Save the Brevo API key and verified sender details before testing.',
            ];
        }

        try {
            $response = $this->request()->get(self::API_BASE_URL.'/account');
        } catch (ConnectionException) {
            return [
                'success' => false,
                'message' => 'Could not reach Brevo. Check server network connectivity.',
            ];
        }

        if (! $response->successful()) {
            return [
                'success' => false,
                'message' => 'Brevo rejected the connection check (HTTP '.$response->status().').',
            ];
        }

        return [
            'success' => true,
            'message' => 'Brevo API key is valid. No email was sent by this test.',
        ];
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withHeaders(['api-key' => $this->credentials->brevoApiKey()])
            ->timeout(10);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
