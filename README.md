# Sendhiiv PHP SDK

The official PHP library for [Sendhiiv](https://sendhiiv.com): send transactional email and SMS, verify one-time codes, and manage suppressions. Includes a **Laravel mail driver**, so your existing Mailables and notifications send through Sendhiiv with one line in `.env`.

- PHP 8.1 or newer, with the `curl` and `json` extensions. No other dependencies.
- Laravel 11, 12 and 13, discovered automatically.

```bash
composer require sendhiiv/sendhiiv-php
```

## Plain PHP

```php
use Sendhiiv\Sendhiiv;
use Sendhiiv\SendhiivException;

$sendhiiv = new Sendhiiv(getenv('SENDHIIV_API_KEY'));

try {
    $result = $sendhiiv->messages->send([
        // from is optional: leave it out to send from the shared address
        // until your own domain is verified
        'from' => 'Acme <hello@yourdomain.com>',
        'to' => 'customer@example.com',
        'subject' => 'Welcome aboard',
        'html' => '<p>Your account is ready.</p>',
    ], idempotencyKey: 'welcome-42');

    $messageId = $result['data'][0]['id']; // store it: webhooks carry it as message_id
} catch (SendhiivException $e) {
    echo $e->status;      // 400, 401, 402, 429… or 0 for a network error
    echo $e->errorCode;   // "CONTENT_COMPLIANCE_BLOCKED", "QUOTA_EXCEEDED"…
    print_r($e->compliance()); // the reasons, when content was blocked
}
```

Every field the API accepts can be passed, in `snake_case` as in the [API reference](https://sendhiiv.com/docs/email/send/), or in `camelCase` (`replyTo`, `templateKey`, `sendMode`…).

### SMS and one-time codes

```php
$sendhiiv->sms->send(['to' => '08031234567', 'message' => 'Your order has shipped.']);

$v = $sendhiiv->verify->send(['to' => '08031234567', 'app_name' => 'Acme']);
// later, when the user types the code:
$check = $sendhiiv->verify->check(['id' => $v['data']['id'], 'code' => $typedCode]);
if (!$check['data']['valid']) {
    // $check['data']['result']: "incorrect", "expired", "max_attempts", …
}
```

### Everything else

```php
$sendhiiv->messages->get('msg_…');                  // one message's status
$sendhiiv->sms->get('sms_…');
foreach ($sendhiiv->sms->listAll(['status' => 'failed']) as $sms) { /* … */ }
$sendhiiv->sms->balance();
$sendhiiv->verify->cancel('vrf_…');
$sendhiiv->suppressions->list(['reason' => 'bounce']);
$sendhiiv->suppressions->add(['email' => 'jane@example.com', 'reason' => 'unsubscribe']);
$sendhiiv->suppressions->remove('jane@example.com');
$sendhiiv->suppressions->import(['reason' => 'bounce', 'csv' => file_get_contents('bounces.csv')]);
```

### Options

```php
new Sendhiiv([
    'apiKey' => getenv('SENDHIIV_API_KEY'),
    'timeoutMs' => 30000, // per request
    'maxRetries' => 2,
]);
```

## Laravel

### 1. Add your key

```ini
SENDHIIV_API_KEY=sh_live_xxxxxxxx
MAIL_MAILER=sendhiiv
MAIL_FROM_ADDRESS=hello@yourdomain.com
MAIL_FROM_NAME="${APP_NAME}"
```

That's it. The package registers itself and adds the `sendhiiv` mailer for you, so you don't need to edit `config/mail.php`.

### 2. Send as usual

```php
Mail::to($user)->send(new OrderShipped($order));
$user->notify(new InvoicePaid($invoice));
```

Each send is a tracked Sendhiiv API send, with delivery, opens, clicks and bounces in your dashboard. Laravel's message id is the Sendhiiv `msg_…` id.

**How a Laravel email maps to Sendhiiv:**

- Every To, Cc and Bcc recipient gets their **own copy**, so recipients don't see each other's addresses.
- Attachments are sent as they are (10 MB per message in total).
- To make a send safe to retry, for example from a queued job, set a key:

  ```php
  public function headers(): Headers
  {
      return new Headers(text: ['X-Sendhiiv-Idempotency-Key' => "receipt-{$this->order->id}"]);
  }
  ```

  The header is used as the idempotency key and not sent to recipients.

### SMS, Verify and the rest

Use the facade or inject the client:

```php
use Sendhiiv\Laravel\Facades\Sendhiiv;

Sendhiiv::sms()->send(['to' => $user->phone, 'message' => 'Your code is on its way']);
Sendhiiv::verify()->check(['id' => $request->verification_id, 'code' => $request->code]);

public function __construct(private \Sendhiiv\Sendhiiv $sendhiiv) {}
```

To change the timeout or retries, publish the config: `php artisan vendor:publish --tag=sendhiiv-config`.

## Retries

A `429` rate limit is always retried: it's rejected before anything is queued, so it can't send twice. A timeout, network error or `5xx` is retried only where it can't cause a duplicate:

| Call | Retried on timeout or 5xx? |
| --- | --- |
| Reads (`get`, `list`, `balance`) | Yes |
| `sms->send`, `verify->send` | Yes, always with the same idempotency key (generated if you don't pass one) |
| `messages->send` | No. Pass an `idempotencyKey` and retry it yourself |
| `verify->check` | No. A retry would use up one of the user's attempts |

## Test mode

Use a `sh_test_` key while you build: every check runs, nothing is sent, nothing is charged, and webhooks still fire with `"mode": "test"`. See [Test mode](https://sendhiiv.com/docs/test-mode/).

## Links

- [Docs](https://sendhiiv.com/docs/) · [API reference](https://sendhiiv.com/docs/api/) · [Laravel guide](https://sendhiiv.com/docs/guides/laravel/)
- Support: support@sendhiiv.com

MIT licensed.
