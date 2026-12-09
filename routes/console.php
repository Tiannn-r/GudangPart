<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$deltaInterval = max(1, (int) config('gudang.delta_interval_minutes', 5));

Schedule::command('gudang:pull-fa P9 --mode=delta --trigger=cron')
    ->cron("*/{$deltaInterval} * * * *")
    ->withoutOverlapping(10);

Schedule::command('gudang:pull-fa P9 --mode=full --trigger=cron')
    ->dailyAt('01:30')
    ->withoutOverlapping(30);
