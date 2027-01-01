<?php

namespace Tests\Feature\Engineering;

use App\Mail\EngineeringReportMail;
use App\Models\ActivityLog;
use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Eng\JobPhoto;
use App\Models\InvAttachment;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\SeedLog;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\PhotoStore;
use App\Services\Inventory\ExchangeRates;
use App\Services\Sheet\SheetSeeder;
use App\Services\TwoFactor;
use Database\Seeders\EngineeringEquipmentSeeder;
use App\Support\AdminNav;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Inventory\InventoryTestCase;

/** Engineering pages: what they show, who may open them, and what their forms save. Photo storage is faked. */
class EngineeringScreensTest extends InventoryTestCase
{
    private User $tech;
    private object $store;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->tech = $this->superAdmin();
        // nothing leaves the machine: uploads are remembered, links are made up
        $this->store = new class extends PhotoStore {
            public array $pushed = [];
            public bool $fail = false;

            protected function push(UploadedFile $file, string $folder): array
            {
                if ($this->fail) {
                    throw new \RuntimeException('offline');
                }
                $this->pushed[] = [$file->getClientOriginalName(), $folder];

                return ['public_id' => 'test/' . count($this->pushed), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => $file->getSize()];
            }

            public function signedUrl(JobPhoto $photo): string
            {
                return 'https://files.example.test/' . $photo->public_id;
            }
        };
        $this->app->instance(PhotoStore::class, $this->store);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(User $u): static
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number = '204'): Room
    {
        $b = Building::create(['name' => 'EN' . uniqid()]);
        $f = $b->floors()->create(['number' => 2]);

        return $f->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function machine(array $attrs = []): Asset
    {
        return Asset::create($attrs + ['type' => 'Air conditioner']);
    }

    private function problem(?Room $room = null, ?Asset $asset = null, array $data = []): Job
    {
        return Jobs::report($data + ['room_id' => $room?->id, 'asset_id' => $asset?->id, 'fault' => 'Not cooling', 'noticed_by' => 'guest'], $this->tech)['job'];
    }

    private function photo(string $name = 'leak.jpg'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 120, 'image/jpeg');
    }

    private function reportForm(Room $room, array $data = []): array
    {
        return $data + ['where' => "room:{$room->id}", 'fault' => 'Not cooling', 'details' => 'Blows warm air', 'noticed_by' => 'guest'];
    }

    // ── work list ───────────────────────────────────────────────

    public function test_work_list_shows_open_problems_and_due_checks(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id]);
        $ac->setWarranty(12, Carbon::parse('2026-01-11')); // ends in 12 days
        $ac->save();
        $this->problem($room, $ac, ['details' => 'Blows warm air']);
        $this->machine(['type' => 'Water pump', 'place' => 'Roof', 'check_every_months' => 6, 'next_check_on' => '2026-12-28']);
        $this->machine(['type' => 'Water filter', 'place' => 'Kitchen', 'check_every_months' => 3, 'next_check_on' => '2027-01-03']);
        $this->machine(['type' => 'Boiler', 'place' => 'Basement', 'check_every_months' => 3, 'next_check_on' => '2027-03-01']); // not due yet
        $done = $this->problem($room, $ac, ['fault' => 'Noise']);
        Jobs::finish($done, ['done_note' => 'Tightened'], $this->tech);

        $this->as($this->tech)->get(route('admin.engineering.work.index'))->assertOk()
            ->assertSee(['Room 204', 'Not cooling', 'Blows warm air', 'Today 10:00', 'for a guest'])
            ->assertSee(['Water pump', 'Overdue 2 days', 'Water filter', 'Due in 4 days', 'every 3 months'])
            ->assertSee(['Warranty ends in 12 days', '11 Jan 2027', 'Details needed'])
            ->assertDontSee(['Boiler', 'Tightened']);
    }

    // ── who may open what ───────────────────────────────────────

    public function test_report_only_staff_can_report_and_get_403_elsewhere(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id, 'make' => 'Frostline', 'price' => 620, 'serial' => 'FL-1']);
        $open = $this->problem($room, $ac, ['fault' => 'Noise']);
        $photo = $open->photos()->create(['stage' => 'report', 'public_id' => 'x/1', 'format' => 'jpg', 'original_name' => 'a.jpg']);
        $desk = $this->staff(['engineering.report']);

        $this->as($desk)->get(route('admin.engineering.report.create', ['room' => $room->id]))->assertOk()
            ->assertSee(['Room 204', 'Air conditioner (Frostline)', 'Something not listed', 'Send to Engineering'])
            ->assertDontSee(['620', 'FL-1']);
        $this->as($desk)->getJson(route('admin.engineering.report.machines', ['where' => "room:{$room->id}"]))->assertOk()
            ->assertExactJson([['id' => $ac->id, 'label' => 'Air conditioner (Frostline)']]);
        $this->as($desk)->post(route('admin.engineering.report.store'), $this->reportForm($room, ['asset_id' => $ac->id]))
            ->assertRedirect(route('admin.engineering.report.create'))->assertSessionHas('success', 'Sent to Engineering.');
        $sent = Job::latest('id')->first();
        $this->assertSame([$ac->id, $room->id, $desk->id, 'guest'], [$sent->asset_id, $sent->room_id, $sent->reported_by, $sent->noticed_by]);

        foreach ([
            route('admin.engineering.work.index'), route('admin.engineering.machines.index'), route('admin.engineering.machines.create'),
            route('admin.engineering.machines.show', $ac), route('admin.engineering.machines.check', $ac), route('admin.engineering.jobs.finish', $open),
            route('admin.engineering.jobs.photos.show', [$open, $photo]), route('admin.engineering.setup.index'),
        ] as $url) {
            $this->as($desk)->get($url)->assertForbidden();
        }
        $this->as($desk)->post(route('admin.engineering.jobs.cancel', $open), ['reason' => 'x'])->assertForbidden();
        $this->as($desk)->post(route('admin.engineering.machines.retire', $ac))->assertForbidden();

        // the menu offers the report page to them only
        $this->assertSame(['Report a problem'], array_column(AdminNav::menu($desk)['Engineering'], 'label'));
        $this->assertNotContains('Report a problem', array_column(AdminNav::menu($this->tech)['Engineering'], 'label'));
    }

    /** Beside Help on every admin screen, so nobody has to go looking for the form. */
    public function test_the_header_offers_report_a_problem_to_those_who_may_report(): void
    {
        $href = 'href="' . route('admin.engineering.report.create') . '" class="ph-report"';
        $page = route('admin.profile.edit'); // anybody signed in may open it

        foreach ([$this->tech, $this->staff(['engineering.report'])] as $may) {
            $this->as($may)->get($page)->assertOk()->assertSee($href, false)->assertSee('<span>Report a problem</span>', false);
        }
        // viewing Engineering is not the same tick as reporting
        foreach ([$this->staff([]), $this->staff(['engineering.view'])] as $mayNot) {
            $this->as($mayNot)->get($page)->assertOk()->assertDontSee('class="ph-report"', false);
        }
        // the form itself needs no button to the form
        $this->as($this->tech)->get(route('admin.engineering.report.create'))->assertOk()->assertDontSee('class="ph-report"', false);
    }

    public function test_somewhere_else_and_the_other_places_come_before_the_rooms(): void
    {
        $room = $this->room();
        $this->machine(['type' => 'Generator', 'place' => 'Roof']);

        $html = $this->as($this->tech)->get(route('admin.engineering.report.create'))->assertOk()
            ->assertSeeInOrder(['value="new"', 'Somewhere else…', '<optgroup label="Not in a room">', 'value="place:Roof"', "value=\"room:{$room->id}\""], false)
            ->getContent();
        // directly under "Choose…" and in no group, so it stays on the list whatever is typed to search
        $this->assertMatchesRegularExpression('~<option value="">Choose…</option>\s*<option value="new"[^>]*>Somewhere else…</option>~u', $html);
    }

    public function test_the_header_button_opens_the_report_in_a_popup(): void
    {
        $page = route('admin.profile.edit');
        $src = 'data-report-src="' . e(route('admin.engineering.report.create', ['embed' => 1])) . '"';

        $html = $this->as($this->staff(['engineering.report']))->get($page)->assertOk()
            ->assertSee('id="phReport"', false)->assertSee($src, false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/class="ph-report"[^>]*target=/', $html, 'a plain click stays on the page');
        $this->as($this->staff([]))->get($page)->assertOk()->assertDontSee('id="phReport"', false);
    }

    public function test_the_other_report_a_problem_buttons_open_the_popup_too(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id]);
        $stay = Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-12-29', 'rate' => 95, 'status' => 'in_house']);
        $src = fn (array $with = []) => 'data-report-src="' . e(route('admin.engineering.report.create', ['embed' => 1] + $with)) . '"';
        $html = fn (string $url) => $this->as($this->tech)->get($url)->assertOk()->getContent();

        foreach (['admin.engineering.work.index', 'admin.engineering.machines.index'] as $list) {
            $this->assertSame(2, substr_count($html(route($list)), $src()), $list . ': the page\'s own button and the header\'s');
        }
        $this->assertStringContainsString($src(['asset' => $ac->id]), $html(route('admin.engineering.machines.show', $ac)));
        $this->assertStringContainsString($src(['room' => $room->id]), $html(route('admin.sheet.stays.show', $stay)));
    }

    public function test_only_a_page_the_new_job_shows_on_is_loaded_again_after_the_popup(): void
    {
        $ac = $this->machine(['room_id' => $this->room()->id]);
        $again = fn (string $url) => str_contains($this->as($this->tech)->get($url)->assertOk()->getContent(), 'data-report-reload');

        foreach ([route('admin.engineering.work.index'), route('admin.engineering.machines.index'), route('admin.engineering.machines.show', $ac)] as $url) {
            $this->assertTrue($again($url), $url);
        }
        // elsewhere something half-filled may be on the page
        foreach ([route('admin.engineering.machines.create'), route('admin.engineering.setup.index'), route('admin.profile.edit')] as $url) {
            $this->assertFalse($again($url), $url);
        }
    }

    public function test_the_popup_shows_the_form_alone_and_says_when_it_is_sent(): void
    {
        $room = $this->room();
        $desk = $this->staff(['engineering.report']);
        $popup = route('admin.engineering.report.create', ['embed' => 1]);

        // it sends in the background (no page load in the frame, so Back is left alone) and tells the page underneath
        $this->as($desk)->get($popup)->assertOk()
            ->assertSee('data-eng-popup', false)->assertSee('data-eng-close', false)->assertSee('eng:reported', false)->assertSee('Send to Engineering')
            ->assertDontSee('id="sidebar"', false)->assertDontSee('class="ph-nav"', false);
        $this->as($desk)->get(route('admin.engineering.report.create'))->assertOk()->assertDontSee('eng:reported', false);

        $send = fn (array $data) => $this->as($desk)->postJson(route('admin.engineering.report.store'), $data + ['where' => "room:{$room->id}", 'noticed_by' => 'guest']);
        $send([])->assertStatus(422)->assertJsonValidationErrors(['fault' => 'Choose what kind of problem it is.']);
        $send(['fault' => 'Broken'])->assertOk()->assertExactJson(['message' => 'Problem reported. Sent to Engineering.', 'trouble' => null]);
        $this->assertSame(1, Job::where('room_id', $room->id)->count());
    }

    public function test_the_popup_passes_on_what_did_not_work(): void
    {
        $room = $this->room();
        Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-12-29', 'rate' => 95, 'status' => 'in_house']);

        $this->as($this->tech)->postJson(route('admin.engineering.report.store'), ['where' => "room:{$room->id}", 'fault' => 'Broken', 'noticed_by' => 'guest', 'block_room' => 1])
            ->assertOk()->assertExactJson(['message' => 'Problem reported. Sent to Engineering.', 'trouble' => 'Room 204 was not blocked: a guest is staying in it.']);
    }

    public function test_the_daily_sheet_room_panel_links_to_the_report_form(): void
    {
        $room = $this->room();
        $stay = Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-12-29', 'rate' => 95, 'status' => 'in_house']);
        $url = route('admin.engineering.report.create', ['room' => $room->id]);

        $this->as($this->staff(['sheet.view', 'engineering.report']))->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertSee($url, false);
        $this->as($this->staff(['sheet.view']))->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertDontSee($url, false);
    }

    // ── reporting and photos ────────────────────────────────────

    public function test_report_stores_several_photos(): void
    {
        $room = $this->room();

        $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room, [
            'photos' => [$this->photo('one.jpg'), $this->photo('two.jpg'), $this->photo('three.jpg')], 'block_room' => '1',
        ]))->assertRedirect(route('admin.engineering.work.index'))->assertSessionHas('success');

        $job = Job::latest('id')->first();
        $this->assertSame(['one.jpg', 'two.jpg', 'three.jpg'], $job->photos->pluck('original_name')->all());
        $this->assertSame(['report'], $job->photos->pluck('stage')->unique()->values()->all());
        $this->assertStringContainsString('/engineering-photos/2026', $this->store->pushed[0][1]);
        $this->assertSame('blocked', $room->fresh()->status);

        $this->as($this->tech)->get(route('admin.engineering.jobs.photos.show', [$job, $job->photos[0]]))->assertRedirect('https://files.example.test/test/1');
        // a photo is only served through its own job
        $other = $this->problem($room);
        $this->as($this->tech)->get(route('admin.engineering.jobs.photos.show', [$other, $job->photos[0]]))->assertNotFound();
    }

    public function test_a_report_is_kept_when_a_photo_cannot_be_uploaded_or_the_room_cannot_be_blocked(): void
    {
        $room = $this->room();
        Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-12-29', 'rate' => 95, 'status' => 'in_house']);
        $this->store->fail = true;

        $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room, ['photos' => [$this->photo()], 'block_room' => '1']))
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'Sent to Engineering.') && str_contains($m, 'a guest is staying') && str_contains($m, 'leak.jpg'));

        $this->assertSame('open', Job::latest('id')->first()->status);
        $this->assertSame('active', $room->fresh()->status);
    }

    public function test_a_text_file_is_refused_as_a_photo(): void
    {
        $room = $this->room();
        $before = Job::count();

        $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room, ['photos' => [UploadedFile::fake()->create('notes.txt', 5, 'text/plain')]]))
            ->assertSessionHasErrors('photos.0');
        $this->assertSame($before, Job::count());

        $job = $this->problem($room);
        $this->as($this->tech)->post(route('admin.engineering.jobs.finish', $job), ['done_note' => 'Fixed', 'photos' => [UploadedFile::fake()->create('notes.txt', 5, 'text/plain')]])
            ->assertSessionHasErrors('photos.0');
        $this->assertSame('open', $job->fresh()->status);
        $this->assertSame([], $this->store->pushed);
    }

    public function test_a_report_needs_a_place_a_kind_and_a_machine_that_is_there(): void
    {
        $room = $this->room();
        $elsewhere = $this->machine(['place' => 'Roof']);
        $post = fn (array $data) => $this->as($this->tech)->post(route('admin.engineering.report.store'), $data);

        $post(['noticed_by' => 'staff', 'fault' => 'Noise'])->assertSessionHasErrors('where');
        $post($this->reportForm($room, ['fault' => 'Invented']))->assertSessionHasErrors('fault');
        $post($this->reportForm($room, ['fault' => 'Other', 'details' => '']))->assertSessionHasErrors('details');
        $post($this->reportForm($room, ['asset_id' => $elsewhere->id]))->assertSessionHasErrors('asset_id');
        $post($this->reportForm($room, ['where' => 'new', 'place_new' => '']))->assertSessionHasErrors('place_new');
        $this->assertSame(0, Job::where('room_id', $room->id)->count());

        $post($this->reportForm($room, ['where' => 'new', 'place_new' => 'Laundry', 'block_room' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([null, 'Laundry', false], [Job::latest('id')->first()->room_id, Job::latest('id')->first()->place, Job::latest('id')->first()->blocked_room]);
    }

    // ── finishing ───────────────────────────────────────────────

    public function test_finish_records_history_and_cost_hidden_without_see_costs(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id, 'price' => 620]);
        $job = $this->problem($room, $ac, ['block_room' => true]);

        $this->as($this->tech)->get(route('admin.engineering.jobs.finish', $job))->assertOk()
            ->assertSee(['Finish the job', 'What was done?', 'Part used', 'Something else', 'Paid by', 'Save to history']);
        $this->as($this->tech)->post(route('admin.engineering.jobs.finish', $job), ['part' => 'other'])->assertSessionHasErrors(['done_note', 'part_name']);

        $this->as($this->tech)->post(route('admin.engineering.jobs.finish', $job), [
            'done_note' => 'Motor replaced', 'done_by_name' => 'A technician', 'cost' => '85', 'paid_by' => 'hotel',
            'part' => 'other', 'part_name' => 'Fan motor', 'part_serial' => 'FM-1', 'part_warranty_months' => '24',
            'photos' => [$this->photo('after.jpg')],
        ])->assertRedirect(route('admin.engineering.machines.show', $ac))->assertSessionHas('success', 'Saved to history.');

        $done = $job->fresh();
        $this->assertSame(['done', 'Motor replaced', 85.0], [$done->status, $done->done_note, $done->cost]);
        $this->assertSame(['finish'], $done->photos->pluck('stage')->all());
        $this->assertSame('active', $room->fresh()->status);

        $this->as($this->tech)->get(route('admin.engineering.machines.show', $ac))->assertOk()
            ->assertSee(['Motor replaced', 'done by A technician', ExchangeRates::symbol() . '85.00', ExchangeRates::symbol() . '620.00', 'Parts fitted', 'Fan motor', 'FM-1', 'In warranty']);
        $this->as($this->staff(['engineering.view']))->get(route('admin.engineering.machines.show', $ac))->assertOk()
            ->assertSee(['Motor replaced', 'done by A technician', 'Fan motor'])
            ->assertDontSee(['85.00', '620.00']);

        // the second person is told, and nothing changes
        $this->as($this->tech)->post(route('admin.engineering.jobs.finish', $job), ['done_note' => 'Again'])
            ->assertRedirect(route('admin.engineering.work.index'))->assertSessionHas('error', 'This job is already finished or cancelled.');
        $this->assertSame('Motor replaced', $job->fresh()->done_note);
    }

    public function test_the_cost_box_and_a_posted_cost_need_see_costs(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id, 'check_every_months' => 3, 'next_check_on' => '2027-01-03']);
        $finish = route('admin.engineering.jobs.finish', $this->problem($room, $ac));
        $check = route('admin.engineering.machines.check', $ac);
        $editor = $this->staff(['engineering.view', 'engineering.edit']);
        $costs = $this->staff(['engineering.view', 'engineering.edit', 'engineering.see_costs']);

        foreach ([$finish, $check] as $form) {
            $this->as($costs)->get($form)->assertOk()->assertSee('name="cost"', false);
            $this->as($editor)->get($form)->assertOk()->assertSee('name="paid_by"', false)->assertDontSee('name="cost"', false);
        }
        $this->as($editor)->post($finish, ['done_note' => 'Cleaned', 'cost' => '50'])->assertSessionHas('success', 'Saved to history.');
        $this->as($editor)->post($check, ['due' => '2027-01-03', 'cost' => '60'])->assertSessionHasNoErrors();

        $this->assertSame([null, null], $ac->jobs()->where('status', 'done')->orderBy('id')->pluck('cost')->all());
    }

    public function test_cancelling_a_report_needs_delete_and_frees_the_room(): void
    {
        $room = $this->room();
        $job = $this->problem($room, null, ['block_room' => true]);
        $editor = $this->staff(['engineering.view', 'engineering.edit']);

        $this->as($editor)->post(route('admin.engineering.jobs.cancel', $job), ['reason' => 'x'])->assertForbidden();
        $this->as($this->tech)->post(route('admin.engineering.jobs.cancel', $job), [])->assertSessionHasErrors('reason');
        $this->as($this->tech)->from(route('admin.engineering.jobs.finish', $job))->post(route('admin.engineering.jobs.cancel', $job), ['reason' => 'Reported twice'])
            ->assertRedirect(route('admin.engineering.work.index'))->assertSessionHas('success', 'Report cancelled.');

        $this->assertSame(['cancelled', 'Reported twice'], [$job->fresh()->status, $job->fresh()->cancel_reason]);
        $this->assertSame('active', $room->fresh()->status);
        $this->as($this->tech)->get(route('admin.engineering.jobs.finish', $job))->assertRedirect(route('admin.engineering.work.index'));
    }

    // ── machine page ────────────────────────────────────────────

    public function test_machine_page_shows_repeat_warning(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id]);
        Carbon::setTestNow('2026-04-12 09:00:00');
        Jobs::finish($this->problem($room, $ac), ['done_note' => 'Motor replaced', 'part_name' => 'Fan motor', 'part_warranty_months' => 24], $this->tech);
        Carbon::setTestNow('2026-12-30 09:00:00');
        $open = $this->problem($room, $ac);

        $this->as($this->tech)->get(route('admin.engineering.machines.show', $ac))->assertOk()
            ->assertSee(['Same problem as 12 Apr 2026.', 'warranty until 12 Apr 2028', 'Finish the job', '(open)']);
        $this->as($this->tech)->get(route('admin.engineering.jobs.finish', $open))->assertOk()->assertSee('Same problem as 12 Apr 2026.');
        $this->as($this->tech)->get(route('admin.engineering.work.index'))->assertOk()->assertSee('Same problem as 12 Apr 2026');
    }

    public function test_add_edit_and_retire_a_machine(): void
    {
        $room = $this->room();
        $post = fn (array $data) => $this->as($this->tech)->post(route('admin.engineering.machines.store'), $data);

        $post(['where' => "room:{$room->id}"])->assertSessionHasErrors('type');
        $post([
            'where' => "room:{$room->id}", 'type' => 'Television', 'make' => 'Vista', 'model' => '43', 'serial' => 'V-9', 'bought_on' => '2026-01-11',
            'price' => '300', 'warranty_months' => '12', 'check_every_months' => '3',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Machine added.');

        $tv = Asset::where('serial', 'V-9')->firstOrFail();
        $this->assertSame(['installed', $room->id, 300.0, '2027-01-11', '2027-03-30'], [
            $tv->state(), $tv->room_id, $tv->price, $tv->warranty_ends_on->toDateString(), $tv->next_check_on->toDateString(),
        ]);
        $this->assertSame(['Put in Room 204'], $tv->jobs->pluck('done_note')->all());

        // without "See costs" the price is neither shown nor touched
        $editor = $this->staff(['engineering.view', 'engineering.edit']);
        $this->as($editor)->get(route('admin.engineering.machines.show', $tv))->assertOk()->assertDontSee('name="price"', false);
        $this->as($editor)->put(route('admin.engineering.machines.update', $tv), ['type' => 'Television', 'make' => 'Vista', 'model' => '43', 'no_serial' => '1', 'price' => '1', 'warranty_months' => '0'])
            ->assertSessionHasNoErrors();
        $tv->refresh();
        $this->assertSame([300.0, null, true, 0, null, 3], [$tv->price, $tv->serial, $tv->no_serial, $tv->warranty_months, $tv->warranty_ends_on, $tv->check_every_months]);

        $this->as($editor)->put(route('admin.engineering.machines.update', $tv), ['_section' => 'check', 'check_every_months' => '', 'next_check_on' => '2027-01-01']);
        $this->assertSame([null, null, 'Television'], [$tv->fresh()->check_every_months, $tv->fresh()->next_check_on, $tv->fresh()->type]);

        $this->as($editor)->post(route('admin.engineering.machines.retire', $tv))->assertForbidden();
        $this->as($this->tech)->post(route('admin.engineering.machines.retire', $tv), ['retired_note' => 'Screen broken'])->assertSessionHas('success');
        $this->assertSame('retired', $tv->fresh()->state());
        $this->as($this->tech)->get(route('admin.engineering.machines.index'))->assertOk()->assertDontSee('Vista 43');
        $this->as($this->tech)->get(route('admin.engineering.machines.index', ['show' => 'retired']))->assertOk()->assertSee('Vista 43');
        $this->as($this->tech)->get(route('admin.engineering.machines.show', $tv))->assertOk()->assertSee(['Retired on', 'Screen broken', 'Put in Room 204']);
    }

    public function test_a_machine_with_an_open_job_cannot_be_retired(): void
    {
        $room = $this->room('312');
        $ac = $this->machine(['room_id' => $room->id, 'serial' => 'OPEN-1']);
        $this->problem($room, $ac);

        $this->as($this->tech)->post(route('admin.engineering.machines.retire', $ac))->assertSessionHas('error', 'Finish or cancel its open job first.');
        $this->assertNull($ac->fresh()->retired_at);
    }

    public function test_the_machines_list_searches_and_shows_status(): void
    {
        $room = $this->room('311');
        $this->problem($room, $this->machine(['room_id' => $room->id, 'serial' => 'AAA-1']));
        $this->machine(['type' => 'Water pump', 'place' => 'Roof', 'serial' => 'BBB-2', 'check_every_months' => 1, 'next_check_on' => '2026-12-01']);

        $list = fn (string $q) => $this->as($this->tech)->get(route('admin.engineering.machines.index', ['q' => $q]))->assertOk();
        $list('Room 311')->assertSee(['AAA-1', 'Problem open'])->assertDontSee('BBB-2');
        $list('bbb')->assertSee(['BBB-2', 'Check overdue'])->assertDontSee('AAA-1');
        $list('nothing like it')->assertSee('No machine matches.');
    }

    public function test_move_keeps_history(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id]);
        Jobs::finish($this->problem($room, $ac), ['done_note' => 'Cleaned the filter'], $this->tech);

        $this->as($this->tech)->post(route('admin.engineering.machines.move', $ac), ['where' => 'new', 'place_new' => 'Reception'])
            ->assertRedirect(route('admin.engineering.machines.show', $ac))->assertSessionHas('success', 'Moved to Reception.');

        $this->assertSame([null, 'Reception'], [$ac->fresh()->room_id, $ac->fresh()->place]);
        $this->as($this->tech)->get(route('admin.engineering.machines.show', $ac))->assertOk()
            ->assertSee(['Moved from Room 204 to Reception', 'Cleaned the filter']);
        $this->as($this->tech)->post(route('admin.engineering.machines.move', $ac), ['where' => 'place:Reception'])->assertSessionHas('error', 'It is there already.');
    }

    public function test_marking_a_regular_check_done_saves_it_once(): void
    {
        $filter = $this->machine(['type' => 'Water filter', 'place' => 'Kitchen', 'check_every_months' => 3, 'next_check_on' => '2027-01-03']);
        $url = route('admin.engineering.machines.check', $filter);

        $this->as($this->tech)->get($url)->assertOk()->assertSee(['Regular check done', 'Save to history', 'value="2027-01-03"'], false);
        $this->as($this->tech)->post($url, ['due' => '2027-01-03', 'done_note' => 'Cartridge washed', 'photos' => [$this->photo()]])
            ->assertRedirect(route('admin.engineering.machines.show', $filter))->assertSessionHas('success', 'Check saved. Next check on 30 Mar 2027.');
        // the same form sent again
        $this->as($this->tech)->post($url, ['due' => '2027-01-03'])->assertSessionHas('error', 'This check was already saved.');

        $this->assertSame(1, $filter->jobs()->where('kind', 'check')->count());
        $this->assertSame(1, $filter->jobs()->first()->photos()->count());
        $this->as($this->tech)->get(route('admin.engineering.machines.show', $filter))->assertSee('Regular check: Cartridge washed');
    }

    // ── setup ───────────────────────────────────────────────────

    public function test_setup_saves_the_fault_list_and_notice_days(): void
    {
        $setup = $this->staff(['engineering.view', 'engineering.setup']);

        $this->as($this->staff(['engineering.view', 'engineering.edit']))->get(route('admin.engineering.setup.index'))->assertForbidden();
        $this->as($setup)->get(route('admin.engineering.setup.index'))->assertOk()->assertSee('Not cooling');
        $this->as($setup)->put(route('admin.engineering.setup.update'), ['faults' => " \r\n ", 'warranty_notice_days' => 14, 'check_notice_days' => 3])->assertSessionHasErrors('faults');
        $this->as($setup)->put(route('admin.engineering.setup.update'), ['faults' => "Smoke\r\n\r\n smoke \r\nOther", 'warranty_notice_days' => 14, 'check_notice_days' => 3])
            ->assertSessionHasNoErrors();

        $this->assertSame([['Smoke', 'Other'], 14, 3], [EngineeringSettings::faults(), EngineeringSettings::warrantyNoticeDays(), EngineeringSettings::checkNoticeDays()]);
        $this->assertSame('engineering', Setting::where('key', EngineeringSettings::FAULTS)->value('group'));
    }

    // ── email about a new problem ───────────────────────────────

    private function alertTo(string $address): void
    {
        Setting::set(EngineeringSettings::REPORT_EMAIL, $address, EngineeringSettings::GROUP);
    }

    public function test_the_address_for_new_reports_is_kept_in_engineering_setup(): void
    {
        $form = ['faults' => 'Noise', 'warranty_notice_days' => 30, 'check_notice_days' => 7];
        $save = fn (string $email) => $this->as($this->tech)->put(route('admin.engineering.setup.update'), $form + ['report_email' => $email]);

        $save('not an address')->assertSessionHasErrors('report_email');
        $this->assertNull(EngineeringSettings::reportEmail());

        $save(' maintenance@example.test ')->assertSessionHasNoErrors();
        $this->assertSame('maintenance@example.test', EngineeringSettings::reportEmail());
        $this->as($this->tech)->get(route('admin.engineering.setup.index'))->assertOk()
            ->assertSee('name="report_email" value="maintenance@example.test"', false);

        $save('')->assertSessionHasNoErrors();
        $this->assertNull(EngineeringSettings::reportEmail());
    }

    public function test_a_new_report_is_emailed_to_that_address(): void
    {
        Mail::fake();
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id, 'make' => 'Frostline', 'price' => 98765, 'serial' => 'FL-SERIAL-1']);
        $this->alertTo('maintenance@example.test');

        $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room, ['asset_id' => $ac->id, 'photos' => [$this->photo()]]))
            ->assertSessionHas('success', 'Sent to Engineering.');

        Mail::assertSent(EngineeringReportMail::class, 1);
        Mail::assertSent(EngineeringReportMail::class, function (EngineeringReportMail $mail) {
            $html = $mail->render();
            foreach (['Room 204', 'Air conditioner (Frostline)', 'Not cooling', 'Blows warm air', 'for a guest', '1 photo', route('admin.engineering.work.index')] as $part) {
                $this->assertStringContainsString($part, $html);
            }
            $this->assertStringNotContainsString('98765', $html, 'no costs by email');
            $this->assertStringNotContainsString('FL-SERIAL-1', $html);

            return $mail->hasTo('maintenance@example.test') && $mail->hasSubject('Problem reported: Room 204, Not cooling');
        });
    }

    public function test_nothing_is_emailed_without_a_proper_address(): void
    {
        Mail::fake();
        $room = $this->room();
        foreach (['', 'not an address'] as $address) {
            $this->alertTo($address);
            $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room))->assertSessionHas('success');
        }

        Mail::assertNothingSent();
        $this->assertSame(2, Job::where('room_id', $room->id)->count());
    }

    public function test_a_dead_mail_server_does_not_stop_a_report(): void
    {
        $this->alertTo('maintenance@example.test');
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('mail server down'));
        $room = $this->room();

        $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room))->assertSessionHas('success', 'Sent to Engineering.');

        $this->assertSame(1, Job::where('room_id', $room->id)->count());
    }

    public function test_the_report_email_can_be_previewed_with_the_other_email_designs(): void
    {
        $this->as($this->tech)->get(route('admin.email-design.preview', 'engineering_report'))->assertOk()->assertSee('Not cooling');
    }

    // ── machines with no room or place ──────────────────────────

    public function test_a_machine_can_be_added_without_a_room_or_a_place(): void
    {
        $this->as($this->tech)->get(route('admin.engineering.machines.create'))->assertOk()
            ->assertSee('Room or place (optional)')->assertDontSee('data-eng-where required', false);

        $this->as($this->tech)->post(route('admin.engineering.machines.store'), ['type' => 'Generator', 'where' => ''])->assertSessionHasNoErrors();
        $gen = Asset::where('type', 'Generator')->latest('id')->firstOrFail();

        $this->assertSame([null, null, 'installed', 'No place set'], [$gen->room_id, $gen->place, $gen->state(), $gen->whereLabel()]);
        $this->assertSame(0, Job::where('asset_id', $gen->id)->count(), 'it was not put anywhere');
        $this->as($this->tech)->get(route('admin.engineering.machines.index', ['q' => 'Generator']))->assertSee('No place set');
        $this->as($this->tech)->get(route('admin.engineering.machines.index', ['show' => 'stock', 'q' => 'Generator']))->assertDontSee('No place set');

        // given a place later, its history starts there
        $this->as($this->tech)->post(route('admin.engineering.machines.move', $gen), ['where' => 'new', 'place_new' => 'Yard'])->assertSessionHas('success');
        $this->assertSame('Put in Yard', Job::where('asset_id', $gen->id)->value('done_note'));
    }

    public function test_a_place_that_is_chosen_for_a_new_machine_must_be_a_real_one(): void
    {
        $store = fn (array $where) => $this->as($this->tech)->post(route('admin.engineering.machines.store'), ['type' => 'Generator'] + $where);

        $store(['where' => 'room:999999'])->assertSessionHasErrors('where');
        $store(['where' => 'new', 'place_new' => ''])->assertSessionHasErrors('place_new');
        $this->assertSame(0, Asset::where('type', 'Generator')->count());
    }

    public function test_a_machine_with_no_place_can_be_picked_on_a_report_from_anywhere(): void
    {
        $room = $this->room();
        $tv = $this->machine(['type' => 'TV']);
        $ac = $this->machine(['room_id' => $room->id]);
        $list = fn (string $where) => $this->as($this->tech)->getJson(route('admin.engineering.report.machines', ['where' => $where]))->assertOk();

        $list("room:{$room->id}")->assertExactJson([['id' => $ac->id, 'label' => 'Air conditioner'], ['id' => $tv->id, 'label' => 'TV · no place set', 'anywhere' => true]]);
        $list('new')->assertExactJson([['id' => $tv->id, 'label' => 'TV · no place set', 'anywhere' => true]]);

        $this->as($this->tech)->post(route('admin.engineering.report.store'), $this->reportForm($room, ['asset_id' => $tv->id]))->assertSessionHas('success');
        $job = Job::latest('id')->first();
        $this->assertSame([$tv->id, $room->id, null], [$job->asset_id, $job->room_id, $tv->fresh()->room_id]);

        // from its own page the form opens with it chosen
        $this->as($this->tech)->get(route('admin.engineering.report.create', ['asset' => $tv->id]))->assertOk()
            ->assertSee('<option value="' . $tv->id . '" selected', false);
    }

    public function test_the_warranty_of_a_machine_with_no_place_is_still_warned_about(): void
    {
        $gen = $this->machine(['type' => 'Generator']);
        $gen->setWarranty(12, Carbon::parse('2026-01-11'));
        $gen->save();

        $this->assertTrue(Asset::warrantyEndingWithin(30)->whereKey($gen->id)->exists());
    }

    public function test_a_regular_check_works_on_a_machine_with_no_place(): void
    {
        $gen = $this->machine(['type' => 'Generator', 'check_every_months' => 1, 'next_check_on' => '2026-01-01']);

        $this->as($this->tech)->get(route('admin.engineering.work.index'))->assertOk()->assertSee('No place set');
        $this->as($this->tech)->post(route('admin.engineering.machines.check', $gen), [])->assertSessionHas('success');
        $this->assertSame([null, null], [Job::where('asset_id', $gen->id)->value('room_id'), Job::where('asset_id', $gen->id)->value('place')]);
        $this->as($this->tech)->get(route('admin.engineering.machines.show', $gen))->assertOk()->assertSee('Generator, No place set');
    }

    public function test_the_hotels_equipment_list_is_seeded_once(): void
    {
        $names = collect(EngineeringEquipmentSeeder::EQUIPMENT)->flatten();
        $this->assertSame([31, 31], [$names->count(), $names->map(fn ($n) => mb_strtolower($n))->unique()->count()]);
        $room = $this->room();
        $this->machine(['type' => 'TV', 'room_id' => $room->id]); // one the hotel has already entered
        Setting::where('key', EngineeringSettings::FAULTS)->delete();

        $this->seed(EngineeringEquipmentSeeder::class);
        $this->seed(EngineeringEquipmentSeeder::class);

        $this->assertSame(31, Asset::whereIn('type', $names)->count());
        $this->assertSame(1, Asset::where('type', 'TV')->count());
        $this->assertSame(30, Asset::installed()->whereNull('room_id')->whereIn('type', $names)->count(), 'the rest have no room or place');
        $this->assertSame(0, Asset::whereIn('type', ['Drainage smell', 'Humidity', 'Water leakage'])->count(), 'these are problems, not machines');
        $this->assertSame(
            ['Not cooling', 'Leaking', 'No power', 'Noise', 'No picture', 'No internet', 'Broken', 'Drainage smell', 'Humidity', 'Other'],
            EngineeringSettings::faults()
        );
    }

    public function test_the_equipment_seeder_keeps_the_hotels_own_kinds_of_problem(): void
    {
        Setting::set(EngineeringSettings::FAULTS, json_encode(['Door stuck', 'humidity']), EngineeringSettings::GROUP);

        $this->seed(EngineeringEquipmentSeeder::class);
        $this->seed(EngineeringEquipmentSeeder::class);

        $this->assertSame(['Door stuck', 'humidity', 'Drainage smell'], EngineeringSettings::faults());
    }

    // ── rooms with machines ─────────────────────────────────────

    public function test_a_room_floor_or_building_with_machines_cannot_be_deleted(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id]);
        $floor = $room->floor;
        $building = $room->building;
        $delete = fn (string $route, $record) => $this->as($this->tech)->delete(route($route, $record));

        foreach (['rooms' => $room, 'floors' => $floor, 'buildings' => $building] as $what => $record) {
            $delete("admin.sheet-setup.$what.destroy", $record)->assertSessionHas('error', fn (string $m) => str_contains($m, 'Move them first'));
            $this->assertNotNull($record->fresh(), $what);
        }
        $this->assertSame($room->id, $ac->fresh()->room_id);

        // moved away (a retired machine does not hold the room back either)
        Jobs::move($ac, null, 'Store', $this->tech);
        $this->machine(['room_id' => $room->id, 'retired_at' => now()]);
        $delete('admin.sheet-setup.rooms.destroy', $room)->assertSessionHas('success');
        $this->assertNull($room->fresh());
    }

    public function test_removing_excel_data_keeps_a_room_with_a_machine(): void
    {
        $room = $this->room();
        $empty = $room->floor->rooms()->create(['building_id' => $room->building_id, 'number' => '205']);
        $this->machine(['room_id' => $room->id]);
        SeedLog::mark('test', 'room', $room->id);
        SeedLog::mark('test', 'room', $empty->id);

        app(SheetSeeder::class)->remove();

        $this->assertNotNull($room->fresh());
        $this->assertNull($empty->fresh());
    }

    // ── every page ──────────────────────────────────────────────

    public function test_every_engineering_page_renders(): void
    {
        $room = $this->room();
        $ac = $this->machine(['room_id' => $room->id, 'check_every_months' => 1, 'next_check_on' => '2026-12-30']);
        $job = $this->problem($room, $ac);
        $loose = $this->problem($room); // no machine
        $job->photos()->create(['stage' => 'report', 'public_id' => 'x/2', 'format' => 'heic', 'original_name' => 'a.heic']);
        $part = $this->machine(['type' => 'Fan motor', 'parent_id' => $ac->id]);
        $piece = $this->machine(['type' => 'Access point', 'item_id' => $this->food(['name' => 'Access point', 'base_unit' => 'pcs'])->id]);

        $pages = [
            'admin.engineering.work.index' => [], 'admin.engineering.machines.index' => [], 'admin.engineering.machines.create' => [],
            'admin.engineering.machines.show' => [$ac], 'admin.engineering.machines.check' => [$ac], 'admin.engineering.report.create' => [],
            'admin.engineering.jobs.finish' => [$job], 'admin.engineering.setup.index' => [],
        ];
        $viewer = $this->staff(['engineering.view']);
        foreach ($pages as $name => $params) {
            $html = $this->as($this->tech)->get(route($name, $params))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'class="ph-title"'), "$name: title");
            $this->assertSame(1, substr_count($html, 'class="ph-back"'), "$name: Back");
        }
        foreach ([$part, $piece] as $asset) {
            $this->as($this->tech)->get(route('admin.engineering.machines.show', $asset))->assertOk();
        }
        $this->as($this->tech)->get(route('admin.engineering.jobs.finish', $loose))->assertOk()->assertSee('Not listed');
        $this->as($this->tech)->get(route('admin.engineering.machines.index', ['show' => 'stock']))->assertOk()->assertSee('Access point');
        // somebody who may only look sees the pages without the buttons
        foreach ([route('admin.engineering.work.index'), route('admin.engineering.machines.index'), route('admin.engineering.machines.show', $ac)] as $url) {
            $this->as($viewer)->get($url)->assertOk()
                ->assertDontSee(route('admin.engineering.jobs.finish', $job), false)
                ->assertDontSee(route('admin.engineering.jobs.cancel', $job), false)
                ->assertDontSee('action="' . route('admin.engineering.machines.update', $ac) . '"', false);
        }
    }

    // ── what is hidden without "See costs" ──────────────────────

    public function test_history_keeps_no_price_or_cost_from_engineering(): void
    {
        $room = $this->room();
        $this->as($this->tech)->post(route('admin.engineering.machines.store'), ['type' => 'Water pump', 'where' => "room:{$room->id}", 'price' => '620.55'])->assertRedirect();
        $pump = Asset::where('type', 'Water pump')->latest('id')->firstOrFail();
        $this->as($this->tech)->put(route('admin.engineering.machines.update', $pump), ['type' => 'Water pump', 'price' => '640.75'])->assertRedirect();
        // a part from stock: the stock entry behind the fitting has a cost too
        $item = InvItem::create(['category_id' => InvCategory::value('id'), 'name' => 'Impeller ' . uniqid(), 'base_unit' => 'pcs',
            'purchase_unit_factor' => 1, 'count_unit_factor' => 1, 'keeps_record' => true, 'is_active' => true]);
        $opening = $this->entry('opening', $item, 1, 0, null, 'Engineering', ['unit_price' => 73.45]);
        $piece = Asset::where('document_id', $opening->id)->firstOrFail();
        $piece->fill(['make' => 'HydroMax', 'no_serial' => true]);
        $piece->setWarranty(0, null);
        $piece->save();
        $job = $this->problem($room, $pump);
        $this->as($this->tech)->post(route('admin.engineering.jobs.finish', $job), ['done_note' => 'Seal replaced', 'cost' => '85.25', 'part' => 'stock:' . $piece->id])
            ->assertSessionHas('success');

        $logs = ActivityLog::where('module', 'engineering')->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $fields = $logs->flatMap(fn ($l) => collect($l->changes)->flatMap(fn ($c) => array_keys($c['fields'])))->unique();
        $this->assertSame([], $fields->intersect(['price', 'currency', 'cost', 'unit_cost', 'amount', 'total_value'])->values()->all());
        $this->assertContains('done_note', $fields->all());

        $reader = $this->staff(['engineering.view', 'engineering.history']);
        $this->as($reader)->get(route('admin.history.index', ['module' => 'engineering']))->assertOk()
            ->assertSee('Water pump')->assertDontSee(['620.55', '640.75', '85.25', '73.45']);
    }

    public function test_the_supplier_bill_of_a_machine_needs_see_costs(): void
    {
        $doc = InvDocument::create(['type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'posted', 'doc_date' => '2026-12-30', 'created_by' => $this->tech->id]);
        InvAttachment::create(['document_id' => $doc->id, 'public_id' => 'test/bill', 'resource_type' => 'raw', 'format' => 'pdf',
            'original_name' => 'bill-scan.pdf', 'bytes' => 100, 'uploaded_by' => $this->tech->id]);
        $ac = $this->machine(['room_id' => $this->room()->id, 'document_id' => $doc->id]);

        $this->as($this->staff(['engineering.view', 'inventory_purchases.view']))->get(route('admin.engineering.machines.show', $ac))
            ->assertOk()->assertDontSee('bill-scan.pdf');
        $this->as($this->staff(['engineering.view', 'engineering.see_costs', 'inventory_purchases.view']))->get(route('admin.engineering.machines.show', $ac))
            ->assertOk()->assertSee('bill-scan.pdf');
    }
}
