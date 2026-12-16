<?php

namespace Tests\Feature\Sheet;

use App\Models\Invoice;
use App\Models\Sheet\Stay;
use App\Services\StayBilling;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\Support\SheetInvoiceFixtures;
use Tests\TestCase;

/** What is billed and unbilled on a daily-sheet stay, and which invoice money received counts on. */
class StayBillingTest extends TestCase
{
    use DatabaseTransactions, SheetInvoiceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSheetInvoices();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function billing(): StayBilling
    {
        return app(StayBilling::class);
    }

    /** An issued invoice that billed these days and charges of the stay. */
    private function billedOn(Stay $s, float $amount, int $days = 0, float $room = 0, array $charges = [], string $date = '2026-12-12'): Invoice
    {
        $i = Invoice::create(['type' => 'stay', 'issue_date' => $date, 'items' => [], 'subtotal' => $amount, 'total' => $amount, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
        $i->stays()->attach($s->id, ['amount' => $amount, 'days' => $days, 'room_amount' => $room, 'charges' => json_encode($charges ?: (object) [])]);
        $s->unsetRelation('invoices');

        return $i;
    }

    public function test_everything_is_unbilled_on_a_new_stay(): void
    {
        $s = $this->stay(); // 10th to today (14th) = 5 days at 100
        $resto = $this->charge($s, 46);
        $this->charge($s, 9, 'laundry', '2026-12-20'); // dated in the future

        $u = $this->billing()->unbilled($s);
        $this->assertSame(5, $u['days']);
        $this->assertSame('2026-12-10', $u['from']->toDateString());
        $this->assertSame('2026-12-14', $u['to']->toDateString());
        $this->assertEquals(500, $u['room']);
        $this->assertSame([$resto->id], array_column($u['charges'], 'id'));
        $this->assertEquals(546, $u['total']);

        $upTo = $this->billing()->unbilled($s, Carbon::parse('2026-12-11'));
        $this->assertSame(2, $upTo['days']);
        $this->assertEquals(246, $upTo['total']);
    }

    public function test_only_what_no_invoice_has_billed_is_left(): void
    {
        $s = $this->stay();
        $resto = $this->charge($s, 56); // was 46 when invoiced
        $laundry = $this->charge($s, 7, 'laundry');
        $this->billedOn($s, 246, 2, 200, [$resto->id => 46]);

        $u = $this->billing()->unbilled($s->fresh());
        $this->assertSame(3, $u['days']);
        $this->assertSame('2026-12-12', $u['from']->toDateString());
        $this->assertEquals(300, $u['room']);
        $this->assertEquals([$resto->id => 10, $laundry->id => 7], array_column($u['charges'], 'amount', 'id'));
        $this->assertEquals(317, $u['total']);
        $this->assertSame([], $this->billing()->warnings($s->fresh()));
    }

    public function test_reserved_and_cancelled_stays_have_nothing_to_bill(): void
    {
        $this->assertEquals(0, $this->billing()->unbilled($this->stay(null, 'R', '2026-12-10', null, ['status' => 'reserved']))['total']);
        $this->assertEquals(0, $this->billing()->unbilled($this->stay(null, 'C', '2026-12-10', null, ['status' => 'cancelled']))['total']);
    }

    public function test_a_lowered_bill_never_goes_negative_and_warns(): void
    {
        $s = $this->stay(null, 'Low Guest', '2026-12-10', '2026-12-11'); // 2 days
        $resto = $this->charge($s, 20, 'resto', '2026-12-10');
        $this->billedOn($s, 346, 3, 300, [$resto->id => 46, 999999 => 5]);

        $u = $this->billing()->unbilled($s->fresh());
        $this->assertSame(0, $u['days']);
        $this->assertSame([], $u['charges']);
        $this->assertEquals(0, $u['total']);
        $w = implode(' | ', $this->billing()->warnings($s->fresh()));
        $this->assertStringContainsString('3 days', $w);
        $this->assertStringContainsString('46.00', $w);
        $this->assertStringContainsString('removed', $w);
    }

    public function test_a_corrected_rate_warns(): void
    {
        $s = $this->stay();
        $this->billedOn($s, 200, 2, 200);
        $s->update(['rate' => 80]);

        $w = implode(' ', $this->billing()->warnings($s->fresh()));
        $this->assertStringContainsString('160.00', $w);
    }

    public function test_general_money_goes_to_the_oldest_invoice_first_and_targeted_money_to_its_invoice(): void
    {
        $s = $this->stay();
        $old = $this->billedOn($s, 100, 1, 100, [], '2026-12-11');
        $new = $this->billedOn($s, 100, 1, 100, [], '2026-12-13');

        $this->received($s, 150);
        $this->assertEquals([$old->id => 100, $new->id => 50], $this->billing()->paidByInvoice($s->fresh()));

        $this->received($s, 50, $new);
        $this->assertEquals([$old->id => 100, $new->id => 100], $this->billing()->paidByInvoice($s->fresh()));
        $this->assertCount(0, $this->billing()->openInvoices($s->fresh()));
    }

    public function test_money_recorded_against_the_newer_invoice_leaves_the_older_one_open(): void
    {
        $s = $this->stay();
        $old = $this->billedOn($s, 100, 1, 100, [], '2026-12-11');
        $new = $this->billedOn($s, 100, 1, 100, [], '2026-12-13');
        $this->received($s, 60, $new);

        $this->assertEquals([$old->id => 0, $new->id => 60], $this->billing()->paidByInvoice($s->fresh()));
        $open = $this->billing()->openInvoices($s->fresh());
        $this->assertEquals([$old->id => 100, $new->id => 40], $open->pluck('remaining', 'id')->all());
        $this->assertSame([$old->number, $new->number], $open->pluck('number')->all());

        // the invoice pages use the same sharing out
        $this->assertEquals(60, $new->fresh()->paidSummary()['paid']);
        $this->assertSame('unpaid', $old->fresh()->paidSummary()['status']);
        $this->assertEquals(40, $new->fresh()->stayRemaining()->sum());
    }

    public function test_the_migration_fills_in_what_older_collated_invoices_billed(): void
    {
        $s = $this->stay();   // 10 Dec, rate 100
        $resto = $this->charge($s, 46);
        $old = Invoice::create(['type' => 'collated', 'issue_date' => '2026-12-14', 'items' => [['stay_id' => $s->id, 'duration' => 5]], 'subtotal' => 546, 'total' => 546]);
        $old->stays()->attach($s->id, ['amount' => 546]);
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->charge($s, 9, 'laundry', '2026-12-15');   // added after the invoice

        (require database_path('migrations/2026_12_16_000001_add_stay_invoices.php'))->up();

        $billed = app(StayBilling::class)->billed($s->fresh());
        $this->assertSame(5, $billed['days']);
        $this->assertEquals(500, $billed['room']);
        $this->assertEquals([$resto->id => 46], $billed['charges']);
    }
}
