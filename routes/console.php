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

// Two-factor sign-in emergencies (e.g. the only super admin lost their phone and their recovery codes).
Artisan::command('two-factor:disable', function () {
    \App\Models\Setting::set('two_factor_enabled', '0', 'security');
    $this->info('Two-factor sign-in is off. Switch it back on in Settings → Security.');
})->purpose('Turn off two-factor sign-in for the admin panel');

Artisan::command('two-factor:reset {email}', function (string $email, \App\Services\TwoFactor $twoFactor) {
    $user = \App\Models\User::where('email', $email)->first();
    if (!$user) {
        $this->error("No user with the email $email.");
        return 1;
    }
    $twoFactor->reset($user);
    \App\Models\ActivityLog::create([
        'module' => 'auth', 'action' => 'two_factor', 'event' => 'reset', 'user_name' => 'Command line',
        'description' => "Reset two-factor sign-in for {$user->name} (php artisan two-factor:reset)",
        'subject_type' => \App\Models\User::class, 'subject_id' => $user->id, 'subject_label' => $user->name,
    ]);
    $this->info("Two-factor sign-in reset for {$user->name}. At the next sign-in they scan a new QR code.");
})->purpose('Reset one person\'s authenticator app (lost phone)');

// Client Sheet: follow the client's Google Sheet (does nothing until a sheet and the service account key are set up).
\Illuminate\Support\Facades\Schedule::command('sheet:sync --scheduled')->everyMinute()->withoutOverlapping(10)->when(fn () => config('sheet.enabled'));   // once a minute: a shared host kills a schedule:run that stays alive for sub-minute tasks ("Hangup" cron mails)
// Client Sheet: write what staff changed to the client's Google Sheet (does nothing while the push is off or nothing is waiting: one small query).
\Illuminate\Support\Facades\Schedule::command('sheet:push --scheduled')->everyMinute()->withoutOverlapping(10)->when(fn () => config('sheet.enabled'));
// Client Sheet: delete sync history (runs and their changes) older than 3 months so the history tables stay small.
\Illuminate\Support\Facades\Schedule::command('sheet:prune-history')->dailyAt('03:00');
// Client Sheet: Day Close (night audit). Once a minute it checks whether the close time chosen on the Day Close page has passed
// and closes the missing days; does nothing while the automatic close is off (one settings read).
\Illuminate\Support\Facades\Schedule::command('sheet:close-day --scheduled')->everyMinute()->withoutOverlapping(10);
