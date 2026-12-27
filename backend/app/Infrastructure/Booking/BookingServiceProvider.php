<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking;

use App\Application\Booking\BookingPolicy;
use App\Application\Booking\Ports\AppointmentStore;
use App\Application\Booking\Ports\BookingEventPublisher;
use App\Application\Booking\Ports\CustomerAccessTokenIssuer;
use App\Application\Booking\Ports\CustomerStore;
use App\Application\Booking\Ports\OtpChannel;
use App\Application\Booking\Ports\OtpStore;
use App\Application\Booking\Ports\SlotHoldStore;
use App\Domain\Shared\RateCounter;
use App\Infrastructure\Booking\Redis\LaravelRedisClient;
use App\Infrastructure\Booking\Redis\RedisClient;
use App\Infrastructure\Tenancy\TenantRateCounter;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Bindings del flujo público de reserva (E-04).
 */
final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BookingPolicy::class, fn (): BookingPolicy => new BookingPolicy(
            otpTtlSeconds: (int) config('booking.otp.ttl_seconds', 300),
            otpMaxAttempts: (int) config('booking.otp.max_attempts', 5),
            otpPhoneLimit: (int) config('booking.otp.phone_limit', 3),
            otpIpLimit: (int) config('booking.otp.ip_limit', 10),
            otpWindowSeconds: (int) config('booking.otp.window_seconds', 3600),
            holdTtlSeconds: (int) config('booking.hold_ttl_seconds', 180),
            customerTokenDays: (int) config('booking.customer_token_days', 30),
            pendingExpiryMinutes: (int) config('booking.pending_expiry_minutes', 60),
        ));

        $this->app->bind(CustomerStore::class, EloquentCustomerStore::class);
        $this->app->bind(AppointmentStore::class, EloquentAppointmentStore::class);
        $this->app->bind(OtpStore::class, RedisOtpStore::class);
        $this->app->bind(RateCounter::class, TenantRateCounter::class);
        $this->app->bind(CustomerAccessTokenIssuer::class, SanctumCustomerAccessTokenIssuer::class);
        $this->app->bind(BookingEventPublisher::class, LaravelBookingEventPublisher::class);

        $this->app->bind(RedisClient::class, fn (): RedisClient => new LaravelRedisClient(
            $this->app->make(RedisFactory::class),
        ));

        $this->app->bind(SlotHoldStore::class, function (): SlotHoldStore {
            if (config('cache.default') === 'redis') {
                return $this->app->make(RedisSlotHoldStore::class);
            }

            return $this->app->make(CacheSlotHoldStore::class);
        });

        $this->app->bind(OtpChannel::class, function (): OtpChannel {
            if (config('booking.otp.channel') === 'sms') {
                return new SmsOtpChannel(
                    $this->app->make(HttpFactory::class),
                    (string) config('booking.sms.account_sid', ''),
                    (string) config('booking.sms.auth_token', ''),
                    (string) config('booking.sms.from', ''),
                );
            }

            return new LogOtpChannel($this->app->make(LoggerInterface::class));
        });
    }
}
