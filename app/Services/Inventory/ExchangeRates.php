<?php

namespace App\Services\Inventory;

use App\Models\ExchangeRate;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Official exchange rates from the Banque Centrale du Congo (BCC).
 *
 * The BCC publishes each day how many Congolese francs (CDF) buy 1 unit of 21 currencies
 * (buy, sell; we keep the mid rate). Any two currencies convert through the franc:
 * 1 EUR in USD = CDF per EUR ÷ CDF per USD, using the latest rate on or before the date.
 * The hotel currency is the `currency` setting (Settings → General).
 */
class ExchangeRates
{
    public const SOURCE_URL = 'https://www.bcc.cd/marche-des-changes/cours-de-change';
    public const BASE = 'CDF';

    /** Currencies the BCC lists (plus the franc itself), for the supplier form. */
    public const CURRENCIES = [
        'CDF' => 'Congolese franc', 'USD' => 'US dollar', 'EUR' => 'Euro', 'GBP' => 'Pound sterling', 'CNY' => 'Chinese yuan',
        'CHF' => 'Swiss franc', 'JPY' => 'Japanese yen', 'CAD' => 'Canadian dollar', 'AUD' => 'Australian dollar',
        'ZAR' => 'South African rand', 'AED' => 'UAE dirham', 'INR' => 'Indian rupee', 'SAR' => 'Saudi riyal', 'KWD' => 'Kuwaiti dinar',
        'AOA' => 'Angolan kwanza', 'BIF' => 'Burundian franc', 'RWF' => 'Rwandan franc', 'TZS' => 'Tanzanian shilling',
        'UGX' => 'Ugandan shilling', 'XAF' => 'CFA franc (CEMAC)', 'ZMW' => 'Zambian kwacha', 'XDR' => 'IMF SDR',
    ];

    /** @var array<string, float> */
    private array $cache = [];

    /** Hotel currency as printed before amounts: "$" or "USD " (the `currency_symbol` setting). */
    public static function symbol(): string
    {
        $s = trim((string) Setting::get('currency_symbol', '')) ?: strtoupper((string) Setting::get('currency', 'USD'));
        return mb_strlen($s) > 1 ? $s . ' ' : $s;
    }

    public function home(): string
    {
        return strtoupper((string) Setting::get('currency', 'USD')) ?: 'USD';
    }

    /**
     * How many $to (default: hotel currency) one $from is worth on $date (default: today).
     * @throws StockException when either currency has no rate on or before the date
     */
    public function rate(string $from, ?string $to = null, Carbon|string|null $date = null): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to ?? $this->home());
        if ($from === $to) {
            return 1.0;
        }
        $day = Carbon::parse($date ?? Carbon::today())->toDateString();
        return $this->cdf($from, $day) / $this->cdf($to, $day);
    }

    /** Like rate(), but null instead of an error when a rate is missing. */
    public function rateOrNull(string $from, ?string $to = null, Carbon|string|null $date = null): ?float
    {
        try {
            return $this->rate($from, $to, $date);
        } catch (StockException) {
            return null;
        }
    }

    private function cdf(string $currency, string $day): float
    {
        if ($currency === self::BASE) {
            return 1.0;
        }
        $key = "$currency@$day";
        if (!isset($this->cache[$key])) {
            $rate = ExchangeRate::where('currency', $currency)->whereDate('rate_date', '<=', $day)
                ->orderByDesc('rate_date')->value('cdf_per_unit');
            if (!$rate) {
                throw new StockException("No official rate for {$currency} on or before " . Carbon::parse($day)->format('j M Y')
                    . '. Sync the rates or enter one in Inventory Setup → Currencies.');
            }
            $this->cache[$key] = (float) $rate;
        }
        return $this->cache[$key];
    }

    /**
     * Fetch today's BCC page and store its rates (one row per currency per day; a re-run updates them).
     * @return array{date: string, count: int}
     */
    public function sync(): array
    {
        try {
            $html = Http::timeout(25)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; HotelRates/1.0)', 'Accept-Language' => 'fr'])
                ->get(self::SOURCE_URL)->throw()->body();
        } catch (Throwable $e) {
            $this->recordSync(null, 'Could not reach the Banque Centrale du Congo: ' . $e->getMessage());
            throw new StockException('Could not reach the Banque Centrale du Congo website. Try again later or type the rate in.');
        }

        $parsed = self::parseBcc($html);
        if (!$parsed['rates']) {
            $this->recordSync(null, 'The BCC page had no rates in it (the page layout may have changed).');
            throw new StockException('The Banque Centrale du Congo page had no rates in it. Type the rate in for now.');
        }

        $date = $parsed['date'] ?? Carbon::today()->toDateString();
        DB::transaction(function () use ($parsed, $date) {
            foreach ($parsed['rates'] as $code => $r) {
                ExchangeRate::updateOrCreate(['rate_date' => $date, 'currency' => $code],
                    ['cdf_per_unit' => $r['mid'], 'buy' => $r['buy'], 'sell' => $r['sell'], 'source' => 'bcc', 'created_by' => null]);
            }
        });
        $this->cache = [];
        $this->recordSync($date, null);

        return ['date' => $date, 'count' => count($parsed['rates'])];
    }

    /**
     * Read the rates out of the BCC "Cours de change" page. The page embeds them as JSON in its
     * Next.js payload (split across <script> chunks): {"code":"USD","name":…,"buy":2207.4,"sell":2309.26,…,"unit":1}.
     * The date is the "DD/MM/YYYY" shown next to the calendar icon.
     *
     * @return array{date: ?string, rates: array<string, array{mid: float, buy: float, sell: float}>}
     */
    public static function parseBcc(string $html): array
    {
        $text = preg_replace('/"\]\)<\/script><script>self\.__next_f\.push\(\[1,"/', '', $html);
        $text = str_replace('\\"', '"', $text);

        $rates = [];
        preg_match_all('/\{"code":"([A-Z]{3})","name":"[^"]*","buy":([\d.]+),"sell":([\d.]+)[^{}]*?"unit":([\d.]+)\}/', $text, $m, PREG_SET_ORDER);
        foreach ($m as [, $code, $buy, $sell, $unit]) {
            $unit = (float) $unit ?: 1;
            if (isset($rates[$code]) || (float) $buy <= 0 || (float) $sell <= 0) {
                continue;
            }
            $rates[$code] = ['mid' => round(((float) $buy + (float) $sell) / 2 / $unit, 6),
                'buy' => round((float) $buy / $unit, 6), 'sell' => round((float) $sell / $unit, 6)];
        }

        $date = preg_match('#(\d{2})/(\d{2})/(\d{4})</span>#', $html, $d) && checkdate((int) $d[2], (int) $d[1], (int) $d[3])
            ? sprintf('%s-%s-%s', $d[3], $d[2], $d[1]) : null;

        return ['date' => $date, 'rates' => $rates];
    }

    private function recordSync(?string $date, ?string $error): void
    {
        Setting::set('exchange_rates_checked_at', now()->toDateTimeString(), 'inventory');
        Setting::set('exchange_rates_error', $error ?? '', 'inventory');
        if ($date) {
            Setting::set('exchange_rates_synced_at', now()->toDateTimeString(), 'inventory');
        }
    }
}
