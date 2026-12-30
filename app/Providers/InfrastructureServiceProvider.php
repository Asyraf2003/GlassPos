<?php

declare(strict_types=1);

namespace App\Providers;

use App\Adapters\Out\Audit\DatabaseAuditEventWriterAdapter;
use App\Adapters\Out\Audit\DatabaseAuditLogAdapter;
use App\Adapters\Out\Audit\DatabaseAuditLogReaderAdapter;
use App\Adapters\Out\Audit\DatabaseAuditOutboxProcessorAdapter;
use App\Adapters\Out\Audit\DatabaseAuditOutboxWriterAdapter;
use App\Adapters\Out\Auth\LaravelUuidAdapter;
use App\Adapters\Out\Clock\SystemClockAdapter;
use App\Adapters\Out\Idempotency\DatabaseIdempotencyRecordAdapter;
use App\Adapters\Out\Persistence\DatabaseTransactionManagerAdapter;
use App\Adapters\Out\Routing\LaravelRouteUrlGeneratorAdapter;
use App\Application\Audit\UseCases\ProcessAuditOutboxHandler;
use App\Application\Note\Services\AutoSettleNoteRevisionSurplusRefund;
use App\Application\Note\Services\AutoSettleNoteRevisionSurplusRefundDueRecorder;
use App\Application\Note\Services\AutoSettleNoteRevisionSurplusRefundPaymentRecorder;
use App\Application\Note\UseCases\CreateNoteRevisionSurplusRefundDueHandler;
use App\Application\Note\UseCases\RecordNoteRevisionSurplusRefundPaymentHandler;
use App\Application\System\Health\HealthCheckHandler;
use App\Ports\In\HealthCheckUseCase;
use App\Ports\Out\Audit\AuditOutboxProcessorPort;
use App\Ports\Out\AuditEventWriterPort;
use App\Ports\Out\AuditLogPort;
use App\Ports\Out\AuditLogReaderPort;
use App\Ports\Out\ClockPort;
use App\Ports\Out\IdempotencyRecordPort;
use App\Ports\Out\RouteUrlGeneratorPort;
use App\Ports\Out\TransactionManagerPort;
use App\Ports\Out\UuidPort;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class InfrastructureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HealthCheckUseCase::class, HealthCheckHandler::class);

        $this->app->singleton(ClockPort::class, SystemClockAdapter::class);
        $this->app->singleton(RouteUrlGeneratorPort::class, LaravelRouteUrlGeneratorAdapter::class);
        $this->app->singleton(UuidPort::class, LaravelUuidAdapter::class);
        $this->app->singleton(AuditEventWriterPort::class, DatabaseAuditOutboxWriterAdapter::class);
        $this->app->singleton(AuditLogPort::class, DatabaseAuditLogAdapter::class);
        $this->app->singleton(AuditLogReaderPort::class, DatabaseAuditLogReaderAdapter::class);
        $this->app->singleton(AuditOutboxProcessorPort::class, DatabaseAuditOutboxProcessorAdapter::class);
        $this->app->singleton(TransactionManagerPort::class, DatabaseTransactionManagerAdapter::class);
        $this->app->singleton(IdempotencyRecordPort::class, DatabaseIdempotencyRecordAdapter::class);

        $this->app
            ->when([
                AutoSettleNoteRevisionSurplusRefund::class,
                AutoSettleNoteRevisionSurplusRefundDueRecorder::class,
                AutoSettleNoteRevisionSurplusRefundPaymentRecorder::class,
                CreateNoteRevisionSurplusRefundDueHandler::class,
                RecordNoteRevisionSurplusRefundPaymentHandler::class,
                ProcessAuditOutboxHandler::class,
            ])
            ->needs(AuditEventWriterPort::class)
            ->give(DatabaseAuditEventWriterAdapter::class);
    }

    public function boot(): void
    {
        RateLimiter::for(
            'health-check',
            static fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip() ?? 'unknown-ip'),
        );

        RateLimiter::for(
            'report-export',
            static fn (Request $request): Limit => Limit::perMinute(20)
                ->by('export:'.($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown')),
        );

        RateLimiter::for(
            'direct-upload',
            static fn (Request $request): Limit => Limit::perMinute(30)
                ->by('upload:'.($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown')),
        );

        RateLimiter::for(
            'push-subscription',
            static fn (Request $request): Limit => Limit::perMinute(30)
                ->by('push:'.($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown')),
        );
    }
}
