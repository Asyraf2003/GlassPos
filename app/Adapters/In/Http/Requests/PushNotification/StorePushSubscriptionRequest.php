<?php

declare(strict_types=1);

namespace App\Adapters\In\Http\Requests\PushNotification;

use App\Core\PushNotification\PushEndpointUrlPolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class StorePushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'endpoint' => [
                'required',
                'string',
                'url',
                'max:4096',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! PushEndpointUrlPolicy::isAllowed($value)) {
                        $fail('Endpoint push notification tidak didukung atau tidak aman.');
                    }
                },
            ],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:1000'],
            'keys.auth' => ['required', 'string', 'max:1000'],
            'contentEncoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm', 'max:50'],
        ];
    }
}
