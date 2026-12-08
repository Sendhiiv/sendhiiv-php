<?php

declare(strict_types=1);

namespace Sendhiiv\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 *   Sendhiiv::messages()->send(['to' => $user->email, 'subject' => 'Hi', 'html' => '<p>Hi</p>']);
 *   Sendhiiv::sms()->send(['to' => '08031234567', 'message' => 'Your order has shipped.']);
 *   Sendhiiv::verify()->check(['id' => $id, 'code' => $request->code]);
 *
 * @method static \Sendhiiv\Resources\Messages messages()
 * @method static \Sendhiiv\Resources\Sms sms()
 * @method static \Sendhiiv\Resources\Verify verify()
 * @method static \Sendhiiv\Resources\Suppressions suppressions()
 *
 * @see \Sendhiiv\Sendhiiv
 */
final class Sendhiiv extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Sendhiiv\Sendhiiv::class;
    }
}
