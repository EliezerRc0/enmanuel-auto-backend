<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Pending appointments stop blocking the calendar when they expire. The same
 * policy is applied inside the booking transaction, so a stale request never
 * prevents a new booking even if the scheduler has not run yet.
 *
 * The three tasks need a cache store that supports atomic locks, which is
 * the case of the database, Redis, Memcached and DynamoDB stores.
 */
Schedule::command('appointments:expire-pending')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('appointments:send-reminders')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('leads:send-follow-ups')->dailyAt('08:00')->withoutOverlapping()->onOneServer();
