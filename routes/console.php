<?php
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('leads:remind', function (\App\Services\LeadAlertService $alerts) {
    $count = $alerts->sendReminders();
    $this->info("Follow-up reminder sent for {$count} lead(s).");
})->purpose('Email staff about open leads with due follow-ups or passed decision dates');

\Illuminate\Support\Facades\Schedule::command('leads:remind')->dailyAt('09:00');
