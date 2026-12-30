<?php

declare(strict_types=1);

namespace App\Providers;

use App\Adapters\Out\IdentityAccess\CachedActorAccessReaderAdapter;
use App\Adapters\Out\IdentityAccess\CachedAdminCashierAreaAccessStateAdapter;
use App\Adapters\Out\IdentityAccess\CachedAdminTransactionCapabilityStateAdapter;
use App\Adapters\Out\IdentityAccess\DatabaseUserAccessWriterAdapter;
use App\Application\IdentityAccess\Request\IdentityAccessRequestStore;
use App\Ports\Out\IdentityAccess\ActorAccessReaderPort;
use App\Ports\Out\IdentityAccess\AdminCashierAreaAccessStatePort;
use App\Ports\Out\IdentityAccess\AdminTransactionCapabilityStatePort;
use App\Ports\Out\IdentityAccess\UserAccessWriterPort;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class IdentityAccessServiceProvider extends ServiceProvider
{
    private const LOGIN_MAX_ATTEMPTS_PER_MINUTE = 5;
    private const LOGIN_MAX_ATTEMPTS_PER_IP_PER_MINUTE = 15;
    private const LOGIN_MAX_ATTEMPTS_PER_EMAIL_PER_MINUTE = 10;

    public function register(): void
    {
        $this->app->scoped(
            IdentityAccessRequestStore::class,
            fn (): IdentityAccessRequestStore => new IdentityAccessRequestStore()
        );

        $this->app->scoped(ActorAccessReaderPort::class, CachedActorAccessReaderAdapter::class);
        $this->app->scoped(AdminTransactionCapabilityStatePort::class, CachedAdminTransactionCapabilityStateAdapter::class);
        $this->app->scoped(AdminCashierAreaAccessStatePort::class, CachedAdminCashierAreaAccessStateAdapter::class);
        $this->app->scoped(UserAccessWriterPort::class, DatabaseUserAccessWriterAdapter::class);
    }

    public function boot(): void
    {
        RateLimiter::for(
            'web-login',
            function (Request $request): array {
                $email = $this->normalizedLoginEmail($request);
                $ip = $request->ip() ?? 'unknown-ip';

                return [
                    Limit::perMinute(self::LOGIN_MAX_ATTEMPTS_PER_MINUTE)
                        ->by('login:email-ip:'.$email.'|'.$ip),
                    Limit::perMinute(self::LOGIN_MAX_ATTEMPTS_PER_IP_PER_MINUTE)
                        ->by('login:ip:'.$ip),
                    Limit::perMinute(self::LOGIN_MAX_ATTEMPTS_PER_EMAIL_PER_MINUTE)
                        ->by('login:email:'.$email),
                ];
            },
        );
    }

    private function normalizedLoginEmail(Request $request): string
    {
        $email = mb_strtolower(trim((string) $request->input('email')));

        return $email === '' ? 'missing-email' : $email;
    }
}
