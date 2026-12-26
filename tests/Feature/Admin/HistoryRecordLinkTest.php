<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\Sheet\DayClose;
use App\Models\Sheet\ShiftClose;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** History's links back to a record: Day close and Shift close once made the History pages crash. */
class HistoryRecordLinkTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('cs_day_closes')->delete();
        DB::table('cs_shift_closes')->delete();
        DB::table('activity_logs')->delete();
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('sheet_shifts', '["Day","Night"]');
        Setting::set('sheet_google_id', '');
        Carbon::setTestNow('2026-12-14 06:00:00');
        Setting::set('sheet_shift_since', now()->toDateTimeString());
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->admin = User::create(['name' => 'Boss', 'email' => uniqid('hl') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function act()
    {
        return $this->actingAs($this->admin)->withSession([TwoFactor::SESSION => $this->admin->id]);
    }

    /** @return array<string, array{0: \Illuminate\Database\Eloquent\Model, 1: string}> module => [record, its page] */
    private function closeBoth(): array
    {
        $this->act()->post(route('admin.sheet-audit.store'), ['business_date' => '2026-12-14'])->assertRedirect();
        $this->act()->post(route('admin.sheet-shifts.store'), ['business_date' => '2026-12-14', 'shift' => 'Day'])->assertRedirect();
        $day = DayClose::firstOrFail();
        $shift = ShiftClose::firstOrFail();

        return [
            'sheet_audit'  => [$day, route('admin.sheet-audit.show', $day)],
            'sheet_shifts' => [$shift, route('admin.sheet-shifts.show', $shift)],
        ];
    }

    public function test_the_history_page_links_to_a_day_close_and_a_shift_close(): void
    {
        $closes = $this->closeBoth();

        $page = $this->act()->get(route('admin.history.index'))->assertOk();
        foreach ($closes as [, $url]) {
            $page->assertSee('href="' . $url . '"', false);
        }
    }

    public function test_a_closes_own_history_page_links_back_to_it(): void
    {
        foreach ($this->closeBoth() as $module => [$record, $url]) {
            $this->act()->get(route('admin.history.index', ['module' => $module, 'subject_type' => $record::class, 'subject_id' => $record->getKey()]))
                ->assertOk()
                ->assertSee('href="' . $url . '"', false);
        }
    }

    /** Rows written before the fix hold the link as [label, url]. */
    public function test_rows_already_stored_with_a_label_and_url_link_still_open(): void
    {
        $url = url('/admin/sheet/shifts/7');
        ActivityLog::create([
            'user_name' => 'Boss', 'module' => 'sheet_shifts', 'action' => 'create', 'event' => 'created', 'description' => 'Closed Day shift',
            'changes' => [['model' => 'Shift Close', 'id' => 7, 'label' => 'Day shift', 'event' => 'created', 'fields' => [], 'link' => ['label' => 'View', 'url' => $url]]],
        ]);

        $this->act()->get(route('admin.history.index'))->assertOk()->assertSee('href="' . $url . '"', false);
    }
}
