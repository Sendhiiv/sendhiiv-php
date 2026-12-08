<?php

declare(strict_types=1);

namespace Sendhiiv\Tests;

use PHPUnit\Framework\TestCase;
use Sendhiiv\Sendhiiv;
use Sendhiiv\SendhiivException;

final class SendhiivTest extends TestCase
{
    private FakeHttp $http;
    /** @var list<int> */
    private array $slept = [];

    private function client(array $opts = []): Sendhiiv
    {
        $this->http = new FakeHttp();
        return new Sendhiiv(['apiKey' => 'sh_test_123'] + $opts, $this->http, function (int $ms) {
            $this->slept[] = $ms;
        });
    }

    public function testRequiresAnApiKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Sendhiiv('');
    }

    public function testSendsAnEmailWithAuthAndWireFieldNames(): void
    {
        $c = $this->client();
        $this->http->reply(202, ['success' => true, 'data' => [['id' => 'msg_1', 'to' => 'a@b.com']]]);

        $res = $c->messages->send([
            'to' => 'a@b.com',
            'subject' => 'Hi',
            'html' => '<p>Hi</p>',
            'replyTo' => 'help@x.com',
            'templateKey' => 'brand-layout',
            'attachments' => [['filename' => 'a.txt', 'content' => 'aGk=', 'contentType' => 'text/plain']],
        ], idempotencyKey: 'order-1');

        $req = $this->http->requests[0];
        $this->assertSame('POST', $req['method']);
        $this->assertSame('https://api.sendhiiv.com/api/v1/messages', $req['url']);
        $this->assertSame('Bearer sh_test_123', $req['headers']['Authorization']);
        $this->assertSame('order-1', $req['headers']['Idempotency-Key']);
        $this->assertStringStartsWith('sendhiiv-php/', $req['headers']['User-Agent']);
        $body = $this->http->lastJson();
        $this->assertSame('help@x.com', $body['reply_to']);
        $this->assertSame('brand-layout', $body['template_key']);
        $this->assertSame('text/plain', $body['attachments'][0]['content_type']);
        $this->assertArrayNotHasKey('contentType', $body['attachments'][0]);
        $this->assertSame('msg_1', $res['data'][0]['id']);
    }

    public function testEmailSendsCarryNoIdempotencyKeyUnlessGiven(): void
    {
        $c = $this->client();
        $this->http->reply(202, ['success' => true]);
        $c->messages->send(['to' => 'a@b.com', 'text' => 'x']);
        $this->assertArrayNotHasKey('Idempotency-Key', $this->http->requests[0]['headers']);
    }

    public function testApiErrorsBecomeExceptionsWithCodeAndCompliance(): void
    {
        $c = $this->client();
        $this->http->reply(400, [
            'success' => false,
            'error' => 'Content blocked',
            'code' => 'CONTENT_COMPLIANCE_BLOCKED',
            'compliance' => ['score' => 101, 'reasons' => ['High-risk terms']],
        ]);
        try {
            $c->messages->send(['to' => 'a@b.com', 'text' => 'win money']);
            $this->fail('expected an exception');
        } catch (SendhiivException $e) {
            $this->assertSame(400, $e->status);
            $this->assertSame('CONTENT_COMPLIANCE_BLOCKED', $e->errorCode);
            $this->assertSame('Content blocked', $e->getMessage());
            $this->assertSame(['High-risk terms'], $e->compliance()['reasons']);
        }
    }

    public function testQuotaErrorsReadTheMsgField(): void
    {
        $c = $this->client();
        $this->http->reply(402, ['msg' => 'Top up to continue', 'code' => 'INSUFFICIENT_CREDITS']);
        try {
            $c->messages->send(['to' => 'a@b.com', 'text' => 'x']);
            $this->fail('expected an exception');
        } catch (SendhiivException $e) {
            $this->assertSame('Top up to continue', $e->getMessage());
            $this->assertSame('INSUFFICIENT_CREDITS', $e->errorCode);
        }
    }

    public function testRateLimitsAreRetriedHonouringRetryAfter(): void
    {
        $c = $this->client();
        $this->http->reply(429, ['error' => 'slow down'], ['retry-after' => '2'])->reply(202, ['success' => true]);
        $c->messages->send(['to' => 'a@b.com', 'text' => 'x']);
        $this->assertCount(2, $this->http->requests);
        $this->assertSame([2000], $this->slept);
    }

    public function testEmailSendsAreNotRetriedOnServerErrorsOrNetworkFailures(): void
    {
        $c = $this->client();
        $this->http->reply(503, ['error' => 'down']);
        try {
            $c->messages->send(['to' => 'a@b.com', 'text' => 'x']);
            $this->fail('expected an exception');
        } catch (SendhiivException $e) {
            $this->assertSame(503, $e->status);
        }
        $this->assertCount(1, $this->http->requests);

        $c = $this->client();
        $this->http->fail();
        try {
            $c->messages->send(['to' => 'a@b.com', 'text' => 'x']);
            $this->fail('expected an exception');
        } catch (SendhiivException $e) {
            $this->assertSame(0, $e->status);
        }
        $this->assertCount(1, $this->http->requests);
    }

    public function testSmsSendsAlwaysCarryAKeyAndRetryNetworkFailuresWithTheSameKey(): void
    {
        $c = $this->client();
        $this->http->fail()->reply(202, ['success' => true, 'data' => ['batch_id' => 'smsb_1']]);
        $c->sms->send(['to' => '08031234567', 'message' => 'Hi']);
        $this->assertCount(2, $this->http->requests);
        $first = $this->http->requests[0]['headers']['Idempotency-Key'];
        $this->assertStringStartsWith('sdk_', $first);
        $this->assertSame($first, $this->http->requests[1]['headers']['Idempotency-Key']);
    }

    public function testVerifyCheckIsNeverRetried(): void
    {
        $c = $this->client();
        $this->http->fail();
        $this->expectException(SendhiivException::class);
        try {
            $c->verify->check(['id' => 'vrf_1', 'code' => '123456']);
        } finally {
            $this->assertCount(1, $this->http->requests);
        }
    }

    public function testListAllFollowsCursors(): void
    {
        $c = $this->client();
        $this->http
            ->reply(200, ['data' => [['id' => 'sms_1'], ['id' => 'sms_2']], 'has_more' => true, 'next_cursor' => 'c2'])
            ->reply(200, ['data' => [['id' => 'sms_3']], 'has_more' => false]);
        $ids = array_map(fn ($s) => $s['id'], iterator_to_array($c->sms->listAll(['status' => 'failed', 'batchId' => 'b1']), false));
        $this->assertSame(['sms_1', 'sms_2', 'sms_3'], $ids);
        $this->assertStringContainsString('status=failed', $this->http->requests[0]['url']);
        $this->assertStringContainsString('batch_id=b1', $this->http->requests[0]['url']);
        $this->assertStringContainsString('cursor=c2', $this->http->requests[1]['url']);
    }

    public function testPathsAreEncoded(): void
    {
        $c = $this->client();
        $this->http->reply(200, ['success' => true]);
        $c->suppressions->remove('a+b@x.com');
        $this->assertSame('https://api.sendhiiv.com/api/v1/suppressions/a%2Bb%40x.com', $this->http->requests[0]['url']);
        $this->assertSame('DELETE', $this->http->requests[0]['method']);
    }

    public function testMethodAccessorsReturnTheSameResources(): void
    {
        $c = $this->client();
        $this->assertSame($c->messages, $c->messages());
        $this->assertSame($c->sms, $c->sms());
    }
}
