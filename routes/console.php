<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('app:run-daily-digest')
    ->timezone('Asia/Dhaka')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::command('app:generate-guide-drafts')
    ->timezone('Asia/Dhaka')
    ->dailyAt('09:00')
    ->withoutOverlapping();

Schedule::command('app:run-auto-blog')
    ->timezone('Asia/Dhaka')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
