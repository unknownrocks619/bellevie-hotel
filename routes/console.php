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

// Official exchange rates from the Banque Centrale du Congo (published each morning, Kinshasa time); a second run catches late publication.
\Illuminate\Support\Facades\Artisan::command('rates:sync', function (\App\Services\Inventory\ExchangeRates $rates) {
    try {
        $r = $rates->sync();
        $this->info("{$r['count']} rates saved for {$r['date']}.");
    } catch (\App\Services\Inventory\StockException $e) {
        $this->error($e->getMessage());
        return 1;
    }
})->purpose('Fetch today\'s official exchange rates from the Banque Centrale du Congo');
\Illuminate\Support\Facades\Schedule::command('rates:sync')->timezone('Africa/Kinshasa')->dailyAt('10:30');
\Illuminate\Support\Facades\Schedule::command('rates:sync')->timezone('Africa/Kinshasa')->dailyAt('15:30');
