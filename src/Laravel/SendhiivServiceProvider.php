<?php

declare(strict_types=1);

namespace Sendhiiv\Laravel;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Sendhiiv\Sendhiiv;

/**
 * Registered automatically by Laravel's package discovery. Gives you:
 *  - the Sendhiiv client in the container (and the Sendhiiv facade);
 *  - a "sendhiiv" mail transport, so MAIL_MAILER=sendhiiv sends every
 *    Mailable and notification through the Sendhiiv API.
 */
final class SendhiivServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/sendhiiv.php', 'sendhiiv');

        $this->app->singleton(Sendhiiv::class, function ($app) {
            $config = $app['config']->get('sendhiiv', []);
            return new Sendhiiv([
                'apiKey' => (string) ($config['api_key'] ?? ''),
                'baseUrl' => $config['base_url'] ?? Sendhiiv::DEFAULT_BASE_URL,
                'timeoutMs' => (int) ($config['timeout_ms'] ?? 30000),
                'maxRetries' => (int) ($config['max_retries'] ?? 2),
            ]);
        });
        $this->app->alias(Sendhiiv::class, 'sendhiiv');

        // MAIL_MAILER=sendhiiv works without editing config/mail.php: add
        // the mailer entry unless the app defines its own.
        $config = $this->app['config'];
        if (!$config->has('mail.mailers.sendhiiv')) {
            $config->set('mail.mailers.sendhiiv', ['transport' => 'sendhiiv']);
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes(
                [__DIR__ . '/../../config/sendhiiv.php' => $this->app->configPath('sendhiiv.php')],
                'sendhiiv-config',
            );
        }

        Mail::extend('sendhiiv', fn () => new SendhiivTransport($this->app->make(Sendhiiv::class)));
    }
}
