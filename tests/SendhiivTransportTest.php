<?php

declare(strict_types=1);

namespace Sendhiiv\Tests;

use PHPUnit\Framework\TestCase;
use Sendhiiv\Laravel\SendhiivTransport;
use Sendhiiv\Sendhiiv;
use Sendhiiv\SendhiivException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class SendhiivTransportTest extends TestCase
{
    private FakeHttp $http;

    private function transport(): SendhiivTransport
    {
        $this->http = new FakeHttp();
        return new SendhiivTransport(new Sendhiiv('sh_test_123', $this->http, fn () => null));
    }

    public function testSendsAMailableAsOneApiCall(): void
    {
        $t = $this->transport();
        $this->http->reply(202, ['success' => true, 'data' => [['id' => 'msg_42', 'to' => 'a@x.com']]]);

        $email = (new Email())
            ->from(new Address('hello@acme.ng', 'Acme'))
            ->to('a@x.com')
            ->cc('b@x.com')
            ->bcc('c@x.com')
            ->replyTo('help@acme.ng')
            ->subject('Your receipt')
            ->html('<p>Thanks!</p>')
            ->text('Thanks!')
            ->attach('hello', 'note.txt', 'text/plain');

        $sent = $t->send($email);

        $body = $this->http->lastJson();
        $this->assertSame(['a@x.com', 'b@x.com', 'c@x.com'], $body['to']);
        $this->assertSame('Acme <hello@acme.ng>', $body['from']);
        $this->assertSame('help@acme.ng', $body['reply_to']);
        $this->assertSame('Your receipt', $body['subject']);
        $this->assertSame('<p>Thanks!</p>', $body['html']);
        $this->assertSame('Thanks!', $body['text']);
        $this->assertSame('note.txt', $body['attachments'][0]['filename']);
        $this->assertSame(base64_encode('hello'), $body['attachments'][0]['content']);
        $this->assertSame('text/plain', $body['attachments'][0]['content_type']);
        $this->assertSame('msg_42', $sent->getMessageId());
        $this->assertSame('sendhiiv', (string) $t);
    }

    public function testIdempotencyHeaderBecomesTheKeyAndIsNotSentToRecipients(): void
    {
        $t = $this->transport();
        $this->http->reply(202, ['success' => true, 'data' => [['id' => 'msg_1']]]);
        $email = (new Email())->from('hello@acme.ng')->to('a@x.com')->subject('Hi')->text('Hi');
        $email->getHeaders()->addTextHeader(SendhiivTransport::IDEMPOTENCY_HEADER, 'receipt-55');

        $t->send($email);

        $req = $this->http->requests[0];
        $this->assertSame('receipt-55', $req['headers']['Idempotency-Key']);
        $this->assertStringNotContainsString('receipt-55', $req['body']);
    }

    public function testDuplicateRecipientsAreSentOnce(): void
    {
        $t = $this->transport();
        $this->http->reply(202, ['success' => true, 'data' => [['id' => 'msg_1']]]);
        $email = (new Email())->from('hello@acme.ng')->to('a@x.com')->cc('a@x.com')->subject('Hi')->text('Hi');
        $t->send($email);
        $this->assertSame(['a@x.com'], $this->http->lastJson()['to']);
    }

    public function testApiFailuresSurfaceToLaravel(): void
    {
        $t = $this->transport();
        $this->http->reply(402, ['msg' => 'Top up to continue', 'code' => 'INSUFFICIENT_CREDITS']);
        $this->expectException(SendhiivException::class);
        $this->expectExceptionMessage('Top up to continue');
        $t->send((new Email())->from('hello@acme.ng')->to('a@x.com')->subject('Hi')->text('Hi'));
    }
}
