<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('deals:sweep-guards')->everyMinute()->withoutOverlapping();
Schedule::command('coupons:sweep-expired')->everyMinute()->withoutOverlapping();
Schedule::command('support:expire-chat-sessions')->everyMinute()->withoutOverlapping();
Schedule::command('subscriptions:expire-pending')->everyTenMinutes()->withoutOverlapping();
Schedule::command('subscriptions:sync-status')->dailyAt('00:05')->timezone('Asia/Kolkata')->withoutOverlapping();
Schedule::command('subscriptions:sync-status')->hourly()->withoutOverlapping();
Schedule::command('subscriptions:create-daily-orders')->hourlyAt(5)->timezone('Asia/Kolkata')->withoutOverlapping();
