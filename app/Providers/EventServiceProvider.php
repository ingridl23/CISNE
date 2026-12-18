<?php

namespace App\Providers;

use App\Listeners\RegistrarAccesos;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        Failed::class => [RegistrarAccesos::class],
        Login::class => [RegistrarAccesos::class],
        Logout::class => [RegistrarAccesos::class],
        PasswordReset::class => [RegistrarAccesos::class],
        \Laravel\Fortify\Events\TwoFactorAuthenticationFailed::class => [RegistrarAccesos::class],
        \Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed::class => [RegistrarAccesos::class],
        \Laravel\Fortify\Events\TwoFactorAuthenticationDisabled::class => [RegistrarAccesos::class],
        \Laravel\Fortify\Events\RecoveryCodeReplaced::class => [RegistrarAccesos::class],
        \Laravel\Fortify\Events\RecoveryCodesGenerated::class => [RegistrarAccesos::class],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
