<?php

namespace App\Mail\Transports;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

class BrevoTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $endpoint = 'https://api.brevo.com/v3/smtp/email',
        private readonly int $timeout = 10
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (trim($this->apiKey) === '') {
            throw new RuntimeException('Falta configurar BREVO_API_KEY en el entorno.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());

        $fromAddress = $email->getFrom()[0] ?? new Address(
            (string) config('mail.from.address', 'no-reply@riplat.app'),
            (string) config('mail.from.name', 'Riplat')
        );

        $payload = [
            'sender' => $this->formatAddress($fromAddress),
            'to' => array_map(fn (Address $addr) => $this->formatAddress($addr), $email->getTo()),
            'subject' => (string) $email->getSubject(),
        ];

        $cc = $email->getCc();
        if ($cc !== []) {
            $payload['cc'] = array_map(fn (Address $addr) => $this->formatAddress($addr), $cc);
        }

        $bcc = $email->getBcc();
        if ($bcc !== []) {
            $payload['bcc'] = array_map(fn (Address $addr) => $this->formatAddress($addr), $bcc);
        }

        $replyTo = $email->getReplyTo();
        if ($replyTo !== []) {
            $payload['replyTo'] = $this->formatAddress($replyTo[0]);
        }

        $htmlBody = $email->getHtmlBody();
        if (is_string($htmlBody) && $htmlBody !== '') {
            $payload['htmlContent'] = $htmlBody;
        }

        $textBody = $email->getTextBody();
        if (is_string($textBody) && $textBody !== '') {
            $payload['textContent'] = $textBody;
        }

        $response = Http::timeout($this->timeout)
            ->withHeaders([
                'api-key' => $this->apiKey,
                'accept' => 'application/json',
                'content-type' => 'application/json',
            ])
            ->post($this->endpoint, $payload);

        if ($response->failed()) {
            $providerMessage = $response->json('message') ?? $response->body();

            throw new RuntimeException(
                "Brevo API error ({$response->status()}): {$providerMessage}"
            );
        }
    }

    /**
     * @return array{email: string, name?: string}
     */
    private function formatAddress(Address $address): array
    {
        $formatted = ['email' => $address->getAddress()];

        if ($address->getName() !== '') {
            $formatted['name'] = $address->getName();
        }

        return $formatted;
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
