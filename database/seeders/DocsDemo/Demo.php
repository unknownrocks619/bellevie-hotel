<?php

namespace Database\Seeders\DocsDemo;

use App\Models\Image;
use App\Models\ImageRelation;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use LogicException;
use RuntimeException;

/** Shared state and helpers of the documentation demo data (see DocsDemoSeeder). Everything in it is invented. */
class Demo
{
    public const PASSWORD = 'DocsDemo!2026';

    public Carbon $today;

    private Carbon $realNow;

    /** @var array<string, mixed> records that a later part needs, by a short key */
    private array $kept = [];

    public function __construct()
    {
        $this->realNow = Carbon::now();
        $this->today = Carbon::today();
    }

    public function day(int $offset): Carbon
    {
        return $this->today->copy()->addDays($offset);
    }

    public function date(int $offset): string
    {
        return $this->day($offset)->toDateString();
    }

    /** A moment on a day relative to today; a moment that has not come yet is brought back to now. */
    public function moment(int $offset, string $time = '10:00'): Carbon
    {
        $at = $this->day($offset)->setTimeFromTimeString($time);

        return $at->gt($this->realNow) ? $this->realNow->copy() : $at;
    }

    /** Run something as if it were that day and time, so created_at and "today" inside the app agree with the data. */
    public function at(int $offset, string $time, Closure $fn): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($this->moment($offset, $time));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    public function as(User $user, Closure $fn): mixed
    {
        $previous = Auth::user();
        Auth::setUser($user);
        try {
            return $fn();
        } finally {
            $previous ? Auth::setUser($previous) : Auth::guard()->forgetUser();
        }
    }

    /**
     * Call an admin controller action the way a form post would, so figures, numbers and side records are the app's own.
     * A refusal (validation or a flashed error) stops the seeder.
     */
    public function call(string $controller, string $method, array $params, array $input, User $user): mixed
    {
        $previous = app('request');
        $session = app('session.store');
        $session->flush();
        $request = Request::create(rtrim((string) config('app.url'), '/') . '/admin/demo', 'POST', $input);
        $request->setLaravelSession($session);
        app()->instance('request', $request);
        try {
            return $this->as($user, function () use ($controller, $method, $params, $request, $user, $session) {
                $request->setUserResolver(fn () => $user);
                $response = app()->call([app($controller), $method], $params + ['request' => $request]);
                if ($response instanceof RedirectResponse && ($session->get('error') || $session->get('errors'))) {
                    $why = $session->get('error') ?: implode(' ', $session->get('errors')->all());
                    throw new RuntimeException(class_basename($controller) . "::{$method} refused: {$why}");
                }

                return $response;
            });
        } finally {
            $session->flush();
            app()->instance('request', $previous);
        }
    }

    public function keep(string $key, mixed $value): mixed
    {
        return $this->kept[$key] = $value;
    }

    public function get(string $key): mixed
    {
        return $this->kept[$key] ?? throw new LogicException("Demo record {$key} has not been made.");
    }

    public function all(): array
    {
        return $this->kept;
    }

    private int $paymentNo = 0;

    /** Made-up values for the fields a payment method asks for (App\Models\BookingPayment::METHODS). */
    public function paymentInput(string $method, string $who, string $date): array
    {
        $n = str_pad((string) ++$this->paymentNo, 4, '0', STR_PAD_LEFT);

        return match ($method) {
            'cash' => ['voucher_number' => 'DEMO-V-' . $n],
            'card' => ['bank' => 'Demo Bank', 'auth_code' => 'DEMO-AUTH-' . $n, 'last4' => '0000'],
            'cheque' => ['cheque_number' => 'DEMO-CHQ-' . $n, 'bank_name' => 'Sample Credit Union', 'account_owner' => $who, 'cheque_date' => $date],
            'bank_transfer' => ['received_into' => 'Demo Bank', 'sender_name' => $who, 'sender_bank' => 'Sample Credit Union', 'transfer_reference' => 'DEMO-TRF-' . $n, 'transfer_date' => $date],
            'virtual_card' => ['transaction_id' => 'DEMO-VC-' . $n, 'transaction_date' => $date, 'card_holder' => $who],
            default => ['reference' => 'DEMO-OTH-' . $n, 'note' => 'Mobile money (demo)'],
        };
    }

    // ------------------------------------------------------------------ pictures (inline SVG: nothing is uploaded)

    /** A labelled picture as a data: URI, for places that hold a long URL (the image library). */
    public function svg(string $label, string $from = '#14304a', string $to = '#b8902b'): string
    {
        $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='800' height='533' viewBox='0 0 800 533'>"
            . "<defs><linearGradient id='g' x1='0' y1='0' x2='1' y2='1'><stop offset='0' stop-color='{$from}'/><stop offset='1' stop-color='{$to}'/></linearGradient></defs>"
            . "<rect width='800' height='533' fill='url(#g)'/>"
            . "<circle cx='640' cy='130' r='70' fill='#ffffff' fill-opacity='0.18'/>"
            . "<path d='M0 430 L190 260 L330 390 L470 230 L800 450 L800 533 L0 533 Z' fill='#ffffff' fill-opacity='0.14'/>"
            . "<text x='400' y='500' text-anchor='middle' font-family='Georgia,serif' font-size='34' fill='#ffffff'>" . htmlspecialchars($label, ENT_QUOTES) . '</text></svg>';

        return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
    }

    /** A plain coloured picture short enough for a varchar(255) column. */
    public function tiny(string $color = '#b08d57'): string
    {
        return "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Crect width='4' height='3' fill='%23" . ltrim($color, '#') . "'/%3E%3C/svg%3E";
    }

    private int $imageNo = 0;

    public function image(string $label, string $from = '#14304a', string $to = '#b8902b'): Image
    {
        $url = $this->svg($label, $from, $to);
        $slug = \Illuminate\Support\Str::slug($label);

        $n = ++$this->imageNo;

        return Image::create([
            'public_id' => "demo/{$n}-{$slug}", 'url' => $url, 'url_thumb' => $url, 'original_filename' => $slug . '.svg',
            'format' => 'svg', 'resource_type' => 'image', 'width' => 800, 'height' => 533, 'bytes' => strlen($url), 'folder' => 'demo', 'source' => 'demo',
        ]);
    }

    public function attach(Model $model, Image $image, string $type = 'featured'): void
    {
        ImageRelation::attachTo($model, $image, $type);
    }

    /** A scribbled signature as a PNG data URL (null when PHP has no GD). */
    public function signature(): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        $im = imagecreatetruecolor(300, 90);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        $ink = imagecolorallocate($im, 20, 30, 80);
        imagesetthickness($im, 3);
        $x = 20;
        $y = 55;
        foreach ([[18, -30], [14, 38], [22, -24], [12, 18], [30, -8], [16, -22], [20, 34], [34, -16], [28, 4], [40, -12]] as [$dx, $dy]) {
            imageline($im, $x, $y, $x + $dx, $y + $dy, $ink);
            $x += $dx;
            $y += $dy;
        }
        ob_start();
        imagepng($im);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }
}
