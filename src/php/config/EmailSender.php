<?php
require_once __DIR__ . '/EnvLoader.php';

class EmailSender
{
    private string $apiKey;
    private string $fromEmail;
    private string $apiUrl;

    public function __construct()
    {
        $this->apiKey = EnvLoader::get('MAILER_SEND_API_KEY');
        $this->fromEmail = EnvLoader::get('MAILER_SEND_FROM_EMAIL');
        $this->apiUrl = EnvLoader::get('MAILER_SEND_API_URL');
    }

    public function sendRegistrationCode(string $toEmail, string $code): bool
    {
        $subject = 'Registration verification code';
        $text = "Your verification code is: $code. It expires in 10 minutes.";
        $html = "<p>Your verification code is:</p>
                 <h2>$code</h2>
                 <p>This code expires in 10 minutes.</p>";
        return $this->sendEmail($toEmail, $subject, $text, $html);
    }

    public function sendTwoFactorCode(string $toEmail, string $code): bool
    {
        $subject = 'Two-factor authentication code';
        $text = "Your two-factor authentication code is: $code. It expires in 5 minutes.";
        $html = "<p>Your two-factor authentication code is:</p>
                 <h2>$code</h2>
                 <p>This code expires in 5 minutes.</p>";
        return $this->sendEmail($toEmail, $subject, $text, $html);
    }

    private function sendEmail(
        string $toEmail,
        string $subject,
        string $text,
        string $html
    ): bool {
        $payload = [
            "from" => [
                "email" => $this->fromEmail,
                "name" => "E-Commerce App"
            ],
            "to" => [
                [
                    "email" => $toEmail
                ]
            ],
            "subject" => $subject,
            "text" => $text,
            "html" => $html
        ];

        $ch = curl_init($this->apiUrl);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
                'X-Requested-With: XMLHttpRequest'
            ],
            CURLOPT_POSTFIELDS => json_encode($payload)
        ]);

        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode === 202;
    }
}