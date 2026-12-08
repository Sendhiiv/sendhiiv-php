<?php

declare(strict_types=1);

namespace Sendhiiv\Laravel;

use Sendhiiv\Sendhiiv;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

/**
 * A Symfony Mailer transport that sends through the Sendhiiv API, so a
 * Laravel app with MAIL_MAILER=sendhiiv sends every Mailable and
 * notification as a tracked API send.
 *
 * How the message maps to the API:
 *  - Every To, Cc and Bcc recipient gets their own copy (Sendhiiv sends one
 *    message per recipient), so recipients don't see each other's addresses.
 *  - The first From and Reply-To addresses are used.
 *  - Attachments are sent base64-encoded (10 MB total per message).
 *  - An "X-Sendhiiv-Idempotency-Key" header, if set, makes the send safe
 *    to retry; it isn't passed on to recipients.
 *
 * After sending, the message id is the first recipient's msg_… id, which is
 * what Sendhiiv webhooks carry as message_id.
 */
final class SendhiivTransport extends AbstractTransport
{
    public const IDEMPOTENCY_HEADER = 'X-Sendhiiv-Idempotency-Key';

    public function __construct(private readonly Sendhiiv $client)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();

        $result = $this->client->messages->send(
            $this->payload($email, $envelope),
            $email->getHeaders()->get(self::IDEMPOTENCY_HEADER)?->getBodyAsString(),
        );

        $id = $result['data'][0]['id'] ?? null;
        if (is_string($id) && $id !== '') {
            $message->setMessageId($id);
        }
    }

    /** @return array<string, mixed> */
    private function payload(Email $email, Envelope $envelope): array
    {
        $recipients = array_values(array_unique(array_map(
            static fn (Address $a) => $a->getAddress(),
            $envelope->getRecipients(),
        )));

        $from = $email->getFrom()[0] ?? $envelope->getSender();
        $replyTo = $email->getReplyTo()[0] ?? null;

        $payload = [
            'to' => $recipients,
            'from' => self::formatAddress($from),
            'subject' => (string) $email->getSubject(),
        ];
        if ($replyTo !== null) {
            $payload['reply_to'] = self::formatAddress($replyTo);
        }

        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        if ($html !== null) {
            $payload['html'] = is_resource($html) ? stream_get_contents($html) : (string) $html;
        }
        if ($text !== null) {
            $payload['text'] = is_resource($text) ? stream_get_contents($text) : (string) $text;
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $attachments[] = [
                'filename' => $part->getFilename() ?? 'attachment',
                'content' => base64_encode($part->getBody()),
                'content_type' => $part->getMediaType() . '/' . $part->getMediaSubtype(),
            ];
        }
        if ($attachments) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    /**
     * "Name <address>", the form the API documents. Symfony would quote the
     * name ("Acme" <…>); the quotes and any angle brackets are dropped
     * so the name arrives as written.
     */
    private static function formatAddress(Address $address): string
    {
        $name = trim(str_replace(['"', '<', '>'], '', $address->getName()));
        return $name === '' ? $address->getAddress() : "{$name} <{$address->getAddress()}>";
    }

    public function __toString(): string
    {
        return 'sendhiiv';
    }
}
