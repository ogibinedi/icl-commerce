<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('commerce:release-expired-reservations')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::command('commerce:auto-complete-orders --batch=100')
    ->hourly()
    ->withoutOverlapping(30);
