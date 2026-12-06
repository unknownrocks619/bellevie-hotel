<?php

namespace Tests\Feature\Inventory;

use App\Models\ExchangeRate;
use App\Services\Inventory\ExchangeRates;
use App\Services\Inventory\StockException;
use Illuminate\Support\Facades\Http;

class ExchangeRatesTest extends InventoryTestCase
{
    private function fixture(): string
    {
        return file_get_contents(base_path('tests/Fixtures/bcc-cours-de-change.html'));
    }

    public function test_reads_the_official_bcc_page(): void
    {
        $parsed = ExchangeRates::parseBcc($this->fixture());

        $this->assertSame('2026-12-07', $parsed['date']);
        $this->assertCount(21, $parsed['rates']);
        $this->assertEqualsWithDelta(2258.33, $parsed['rates']['USD']['mid'], 0.001);   // (2207.40 + 2309.26) / 2
        $this->assertEqualsWithDelta(2207.40, $parsed['rates']['USD']['buy'], 0.001);
        $this->assertEqualsWithDelta(2440.99, $parsed['rates']['EUR']['mid'], 0.001);
    }

    public function test_sync_stores_the_day_once(): void
    {
        Http::fake(['www.bcc.cd/*' => Http::response($this->fixture())]);

        $first = app(ExchangeRates::class)->sync();
        app(ExchangeRates::class)->sync();

        $this->assertSame('2026-12-07', $first['date']);
        $this->assertSame(21, ExchangeRate::whereDate('rate_date', '2026-12-07')->count());
        $this->assertSame('bcc', ExchangeRate::where('currency', 'USD')->value('source'));
    }

    public function test_a_page_without_rates_is_an_error_and_stores_nothing(): void
    {
        Http::fake(['www.bcc.cd/*' => Http::response('<html>maintenance</html>')]);

        $this->expectException(StockException::class);
        try {
            app(ExchangeRates::class)->sync();
        } finally {
            $this->assertSame(0, ExchangeRate::count());
        }
    }

    public function test_converts_through_the_congolese_franc_with_the_latest_rate_on_or_before_the_date(): void
    {
        $this->setting('currency', 'USD');
        ExchangeRate::create(['rate_date' => '2026-12-01', 'currency' => 'USD', 'cdf_per_unit' => 2000]);
        ExchangeRate::create(['rate_date' => '2026-12-01', 'currency' => 'EUR', 'cdf_per_unit' => 2200]);
        ExchangeRate::create(['rate_date' => '2026-12-05', 'currency' => 'EUR', 'cdf_per_unit' => 2400]);
        $rates = app(ExchangeRates::class);

        $this->assertSame('USD', $rates->home());
        $this->assertEqualsWithDelta(1.1, $rates->rate('EUR', 'USD', '2026-12-03'), 1e-9);  // 2200 / 2000
        $this->assertEqualsWithDelta(1.2, $rates->rate('EUR', 'USD', '2026-12-06'), 1e-9);  // 2400 / 2000
        $this->assertEqualsWithDelta(0.0005, $rates->rate('CDF', 'USD', '2026-12-06'), 1e-12);
        $this->assertSame(1.0, $rates->rate('USD', 'USD', '2026-12-06'));
        $this->assertSame(1.0, $rates->rate('EUR', 'EUR', '2020-01-01'));
    }

    public function test_a_missing_rate_says_what_to_do(): void
    {
        $this->setting('currency', 'USD');
        ExchangeRate::create(['rate_date' => '2026-12-05', 'currency' => 'USD', 'cdf_per_unit' => 2000]);

        $this->expectException(StockException::class);
        $this->expectExceptionMessage('No official rate for EUR');
        app(ExchangeRates::class)->rate('EUR', 'USD', '2026-12-06');
    }

    public function test_setup_syncs_and_takes_a_typed_rate(): void
    {
        Http::fake(['www.bcc.cd/*' => Http::response($this->fixture())]);
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post(route('admin.inventory.setup.rates.sync'))->assertRedirect();
        $this->actingAs($admin)->get(route('admin.inventory.setup.index', ['tab' => 'currencies']))->assertOk()->assertSee('2,258.3300')->assertDontSee('No rates yet');

        $this->actingAs($admin)->post(route('admin.inventory.setup.rates.store'), ['rate_date' => now()->toDateString(), 'currency' => 'EUR', 'cdf_per_unit' => 2500])->assertRedirect();
        $this->assertSame('manual', ExchangeRate::where('currency', 'EUR')->whereDate('rate_date', now())->value('source'));
    }

    public function test_staff_without_setup_edit_cannot_sync(): void
    {
        Http::fake();
        $this->actingAs($this->staff(['inventory_setup.view']))->post(route('admin.inventory.setup.rates.sync'))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_the_sync_command_runs(): void
    {
        Http::fake(['www.bcc.cd/*' => Http::response($this->fixture())]);
        $this->artisan('rates:sync')->assertSuccessful();
        $this->assertSame(21, ExchangeRate::count());
    }
}
