<?php

declare(strict_types=1);

namespace App\Infrastructure\Realtime;

use App\Application\Billing\Events\TransactionRegistered as TransactionRegisteredEvent;
use App\Application\Booking\Events\AppointmentCancelled as AppointmentCancelledEvent;
use App\Application\Booking\Events\AppointmentConfirmed as AppointmentConfirmedEvent;
use App\Application\Booking\Events\AppointmentRescheduled as AppointmentRescheduledEvent;
use App\Application\Booking\Events\AppointmentStatusChanged as AppointmentStatusChangedEvent;
use App\Application\Catalog\Events\ChairBlocked as ChairBlockedEvent;
use App\Application\Queue\Events\QueueUpdated as QueueUpdatedEvent;
use App\Application\Queue\Events\WalkInQueued as WalkInQueuedEvent;
use App\Infrastructure\Realtime\Broadcasts\AppointmentCancelled;
use App\Infrastructure\Realtime\Broadcasts\AppointmentConfirmed;
use App\Infrastructure\Realtime\Broadcasts\AppointmentRescheduled;
use App\Infrastructure\Realtime\Broadcasts\AppointmentStatusChanged;
use App\Infrastructure\Realtime\Broadcasts\ChairBlocked;
use App\Infrastructure\Realtime\Broadcasts\QueueUpdated;
use App\Infrastructure\Realtime\Broadcasts\TransactionRegistered;
use App\Infrastructure\Realtime\Broadcasts\WalkInQueued;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

/**
 * Traduce eventos de dominio en broadcasts versionados (RF-27, T-203).
 */
final class RealtimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RealtimeBroadcaster::class);
    }

    public function boot(): void
    {
        $events = $this->app->make(Dispatcher::class);

        $send = function (object $broadcast): void {
            /** @var RealtimeBroadcaster $broadcaster */
            $broadcaster = $this->app->make(RealtimeBroadcaster::class);
            $broadcaster->send($broadcast);
        };

        $events->listen(
            AppointmentConfirmedEvent::class,
            static function (AppointmentConfirmedEvent $event) use ($send): void {
                $send(new AppointmentConfirmed($event->appointment));
            },
        );

        $events->listen(
            AppointmentCancelledEvent::class,
            static function (AppointmentCancelledEvent $event) use ($send): void {
                $send(new AppointmentCancelled($event->appointment));
            },
        );

        $events->listen(
            AppointmentRescheduledEvent::class,
            static function (AppointmentRescheduledEvent $event) use ($send): void {
                $send(new AppointmentRescheduled($event->appointment));
            },
        );

        $events->listen(
            AppointmentStatusChangedEvent::class,
            static function (AppointmentStatusChangedEvent $event) use ($send): void {
                $send(new AppointmentStatusChanged($event->appointment));
            },
        );

        $events->listen(
            QueueUpdatedEvent::class,
            static function (QueueUpdatedEvent $event) use ($send): void {
                $send(new QueueUpdated($event));
            },
        );

        $events->listen(
            WalkInQueuedEvent::class,
            static function (WalkInQueuedEvent $event) use ($send): void {
                $send(new WalkInQueued($event));
            },
        );

        $events->listen(
            ChairBlockedEvent::class,
            static function (ChairBlockedEvent $event) use ($send): void {
                $send(new ChairBlocked($event));
            },
        );

        $events->listen(
            TransactionRegisteredEvent::class,
            static function (TransactionRegisteredEvent $event) use ($send): void {
                $send(new TransactionRegistered($event));
            },
        );
    }
}
