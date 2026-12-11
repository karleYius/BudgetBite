<?php

namespace App\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

final class MailtrapSandboxTransport extends AbstractTransport
{
    public const NAME = 'mailtrap_sandbox';

    private const ENDPOINTS = [
        'https://sandbox.api.mailtrap.io/api/send',
        'https://sandbox.api.eu.mailtrap.io/api/send',
    ];

    public function __construct(private readonly array $config)
    {
        parent::__construct();
    }

    public static function isConfigured(array $config): bool
    {
        return is_string($config['token'] ?? null)
            && trim($config['token']) !== ''
            && preg_match('/\A[1-9][0-9]*\z/', (string) ($config['inbox_id'] ?? '')) === 1
            && in_array($config['endpoint'] ?? null, self::ENDPOINTS, true);
    }

    protected function doSend(SentMessage $message): void
    {
        if (! self::isConfigured($this->config)) {
            throw $this->failure('missing or invalid sandbox configuration');
        }

        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw $this->failure('unsupported message format');
        }

        $email = MessageConverter::toEmail($original);
        if ($email->getAttachments() !== [] || count($email->getFrom()) !== 1 || count($email->getReplyTo()) > 1) {
            throw $this->failure('unsupported sender, reply-to, or attachment configuration');
        }

        $address = static fn (Address $address): array => ['email' => $address->getAddress(), 'name' => $address->getName()];
        $replyTo = $email->getReplyTo()[0] ?? null;
        $payload = array_filter([
            'from' => $address($email->getFrom()[0]),
            'to' => array_map($address, $email->getTo()),
            'cc' => array_map($address, $email->getCc()),
            'bcc' => array_map($address, $email->getBcc()),
            'reply_to' => $replyTo ? $address($replyTo) : null,
            'subject' => $email->getSubject(),
            'text' => $email->getTextBody(),
            'html' => $email->getHtmlBody(),
        ], static fn ($value): bool => $value !== null && $value !== []);

        try {
            $response = Http::asJson()->acceptJson()->withToken($this->config['token'])
                ->connectTimeout(3)->timeout(8)->withoutRedirecting()
                ->post($this->config['endpoint'].'/'.$this->config['inbox_id'], $payload);
        } catch (ConnectionException) {
            throw $this->failure('connection failed or timed out');
        }

        if (! $response->successful() || $response->json('success') !== true) {
            throw $this->failure('API did not accept the message', $response->status());
        }
    }

    private function failure(string $reason, ?int $status = null): TransportException
    {
        Log::warning('Mailtrap Sandbox delivery failed.', ['reason' => $reason, 'http_status' => $status]);

        return new TransportException('Mailtrap Sandbox could not accept the email.');
    }

    public function __toString(): string
    {
        return self::NAME;
    }
}
