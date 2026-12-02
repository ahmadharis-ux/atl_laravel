<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('digiflazz:reconcile-orders --minutes=1')->everyMinute()->withoutOverlapping();
Schedule::command('orders:expire-pending')->everyTenMinutes()->withoutOverlapping();
Schedule::command('deposits:expire-pending')->everyTenMinutes()->withoutOverlapping();
Schedule::command('deposits:purge-expired-proofs')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('pin:prune')->dailyAt('03:00')->withoutOverlapping();
