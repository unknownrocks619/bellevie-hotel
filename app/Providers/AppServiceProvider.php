<?php
namespace App\Providers;

use App\Models\Setting;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\ImageService::class);
        $this->app->singleton(\App\Services\HistoryRecorder::class);
        // Lead statuses and their triggers, read once per request / queue job (LeadStatus::book(), forgotten when one is saved).
        $this->app->scoped(\App\Support\LeadStatusBook::class);
    }

    public function boot(): void
    {
        $this->configureMail();

        // Inventory pages print amounts in the hotel currency ($cur = "$" or "USD ").
        \Illuminate\Support\Facades\View::composer('admin.inventory.*', fn ($view) => $view->with([
            'cur' => \App\Services\Inventory\ExchangeRates::symbol(), 'home' => app(\App\Services\Inventory\ExchangeRates::class)->home(),
            'tax' => \App\Models\Setting::vatLabel(), // the tax's name from Settings (VAT, GST…)
        ]));

        // The site is Bootstrap, not Tailwind: without this a bare ->links() renders giant arrows.
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // @canroute('admin.rooms.create') ... @endcanroute — hides admin action
        // buttons the signed-in staff member has no permission for.
        // History: collect every model change made during an admin write request (see RecordHistory middleware).
        foreach (['created', 'updated', 'deleted'] as $event) {
            \Illuminate\Support\Facades\Event::listen("eloquent.{$event}: *", function (string $name, array $payload) use ($event) {
                $recorder = $this->app->make(\App\Services\HistoryRecorder::class);
                if ($recorder->isActive() && ($payload[0] ?? null) instanceof \Illuminate\Database\Eloquent\Model) {
                    $recorder->capture($event, $payload[0]);
                }
            });
        }

        // Daily Sheet → every change leaves one line in the change log the open sheets poll (live updates between staff, no websockets).
        // Registered BEFORE PushQueue on purpose: a listener that returns false stops the ones after it (PushQueue's charge listeners do), and this one must always run.
        \App\Services\Sheet\ChangeFeed::register();

        // Client Sheet → changes to a guest go to the outbox for the Google Sheet push (a single cheap insert; the push itself runs in the scheduler).
        \App\Services\Sheet\PushQueue::register();

        // Settings → Email / SMTP → "CC every outgoing email".
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\MailCc::class, 'apply']);
        // Settings → Email / SMTP → "Save a copy in the Sent folder" (IMAP upload after SMTP).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, [\App\Services\SentFolderCopy::class, 'handle']);

        Blade::if('canroute', fn (string $route) => (bool) auth()->user()?->canRoute($route));
        // Guest / client contact details, masked without "See emails & phone numbers" (App\Support\Contact).
        Blade::directive('contactEmail', fn ($v) => "<?php echo e(\\App\\Support\\Contact::email($v)); ?>");
        Blade::directive('contactPhone', fn ($v) => "<?php echo e(\\App\\Support\\Contact::phone($v)); ?>");
        Blade::if('contacts', fn () => \App\Support\Contact::visible());
    }

    /**
     * Local dev always mails through Mailhog via .env (MAIL_HOST/MAIL_PORT above).
     * In every other environment, SMTP is instead sourced from the admin
     * Settings page (Email/SMTP tab) so the host can change it without a deploy.
     */
    private function configureMail(): void
    {
        // Local development: every automatic email goes to MailHog too (see config mail.catch_all).
        if (config('mail.catch_all')) {
            config(['mail.default' => 'catch']);
            return;
        }
        if ($this->app->environment('local', 'testing')) {
            return;
        }

        try {
            if (!Schema::hasTable('settings')) {
                return;
            }

            // Default SMTP account (Settings → Email / SMTP); older installs fall back to the single mail_* settings.
            if (Schema::hasTable('mail_accounts') && ($account = \App\Models\MailAccount::default())) {
                config([
                    'mail.default'                => 'smtp',
                    'mail.mailers.smtp.host'       => $account->host,
                    'mail.mailers.smtp.port'       => $account->port,
                    'mail.mailers.smtp.encryption' => $account->encryption ?: null,
                    'mail.mailers.smtp.username'   => $account->username,
                    'mail.mailers.smtp.password'   => $account->password,
                    'mail.from.address'            => $account->from_address,
                    'mail.from.name'               => $account->from_name ?: Setting::get('hotel_name', config('mail.from.name')),
                ]);
                return;
            }

            $host = Setting::get('mail_host');
            if (!$host) {
                return;
            }

            config([
                'mail.default'               => 'smtp',
                'mail.mailers.smtp.host'     => $host,
                'mail.mailers.smtp.port'     => Setting::get('mail_port', 587),
                'mail.mailers.smtp.username' => Setting::get('mail_username'),
                'mail.mailers.smtp.password' => Setting::get('mail_password'),
                'mail.from.address'          => Setting::get('mail_from_address', config('mail.from.address')),
                'mail.from.name'             => Setting::get('mail_from_name', config('mail.from.name')),
            ]);
        } catch (\Throwable $e) {
            // DB unavailable at boot (e.g. during initial deploy/migrate) — fall back to .env mail config.
        }
    }
}
