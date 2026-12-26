<?php

namespace Tests\Feature\Admin;

use App\Models\Amenity;
use App\Models\BlogCategory;
use App\Models\Booking;
use App\Models\Company;
use App\Models\Document;
use App\Models\Faq;
use App\Models\Guest;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\PageHeader;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The one header of the admin: Back on the left, breadcrumb, title. */
class PageHeaderTest extends TestCase
{
    use DatabaseTransactions;

    /** Admin GET routes that are not pages drawn by layouts.admin: downloads, JSON, fragments, prints, sign-in, the builder. */
    private const NOT_PAGES = '#\.(export|csv|pdf|proof|search|count|status|preview|composer|tab-[a-z]+|lookup|print|download|cards|grid|room|master|stay-cards|pulse|list|config|stays|split-config|compare|availability|key-cards|rooms|item-search|by-category|cloudinaryLibrary|import-template|code|signed|signing-record|file|email-composer|lead-search|history\.csv)$|^admin\.(login|two-factor|builder|login-code|images)\b|\.(emails|versions|activity-files|attachments)\.show$|\.(prints|invoice|invoices|proformas|handover)\.|\.mockup\.|collate-preview|invoices\.show|statementPrint#';

    private function admin(array $attrs = []): User
    {
        return User::create(array_merge(['name' => 'U ' . uniqid(), 'email' => uniqid('ph') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true], $attrs));
    }

    private function act(User $u): static
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    /** @return string[] */
    private function pageRoutes(): array
    {
        return collect(Route::getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods()) && str_starts_with((string) $r->getName(), 'admin.'))
            ->map(fn ($r) => $r->getName())
            ->reject(fn ($n) => preg_match(self::NOT_PAGES, $n))
            ->values()->all();
    }

    public function test_every_admin_page_has_a_parent_that_exists(): void
    {
        foreach ($this->pageRoutes() as $name) {
            $parent = PageHeader::parentOf($name);
            if ($name === 'admin.dashboard') {
                $this->assertNull($parent);
                continue;
            }
            $this->assertNotNull($parent, "$name has no parent");
            $this->assertTrue(Route::has($parent), "$name: parent $parent does not exist");
            $this->assertNotSame($name, $parent, "$name is its own parent");
        }
    }

    public function test_every_list_page_shows_one_header_with_back_on_it(): void
    {
        $admin = $this->admin();
        $checked = 0;
        foreach ($this->pageRoutes() as $name) {
            if (Route::getRoutes()->getByName($name)->parameterNames()) {
                continue;
            }
            $response = $this->act($admin)->get(route($name));
            if ($response->getStatusCode() !== 200) {
                continue;   // redirectors, downloads (bookings.open, statuses) and pages that need a choice first
            }
            $html = $response->getContent();
            if (!str_contains($html, 'class="main-content"')) {
                continue;
            }
            $checked++;
            $this->assertSame(1, substr_count($html, 'class="ph-title"'), "$name: title");
            $this->assertSame($name === 'admin.dashboard' ? 0 : 1, substr_count($html, 'class="ph-back"'), "$name: Back");
            // No page brings its own header or Back button any more.
            foreach (['cs-crumb', 'iv-crumb', 'bk-crumb', 'lx-crumb', 'fx-crumb', 'cs-title"', 'iv-title', 'bi-arrow-left"></i>Back'] as $old) {
                $this->assertStringNotContainsString($old === 'bi-arrow-left"></i>Back' ? 'bi-arrow-left me-1"></i>Back' : 'class="' . rtrim($old, '"'), $html, "$name still draws $old");
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    /** The record pages, whose own Back buttons and title blocks were the most varied. */
    public function test_record_pages_show_one_header_with_back_on_it(): void
    {
        $admin = $this->admin();
        $u = uniqid();
        $type = RoomType::create(['name' => 'T ' . $u, 'slug' => 't-' . $u]);
        $room = Room::create(['room_type_id' => $type->id, 'name' => 'R ' . $u, 'slug' => 'r-' . $u, 'room_number' => substr($u, -6), 'description' => 'x', 'price_per_night' => 80]);
        $lead = Lead::create(['reference' => 'LD-' . $u, 'contact_name' => 'Marie ' . $u]);
        $booking = Booking::create(['booking_reference' => 'BK-' . $u, 'room_id' => $room->id, 'guest_first_name' => 'A', 'guest_last_name' => 'B', 'guest_email' => $u . '@example.test',
            'check_in' => '2027-01-02', 'check_out' => '2027-01-04', 'nights' => 2, 'price_per_night' => 80, 'subtotal' => 160, 'tax_amount' => 0, 'total_amount' => 160]);
        $menu = Menu::create(['name' => 'M ' . $u, 'location' => 'header']);

        $pages = [
            'admin.amenities' => [Amenity::create(['name' => 'Am ' . $u]), ['show', 'edit']],
            'admin.room-types' => [$type, ['show', 'edit']],
            'admin.rooms' => [$room, ['edit']],
            'admin.blog-categories' => [BlogCategory::create(['name' => 'C ' . $u, 'slug' => 'c-' . $u]), ['edit']],
            'admin.pages' => [Page::create(['title' => 'P ' . $u, 'slug' => 'p-' . $u]), ['show', 'edit']],
            'admin.faqs' => [Faq::create(['title' => 'F ' . $u, 'description' => 'x', 'category' => 'general']), ['show', 'edit']],
            'admin.testimonials' => [Testimonial::create(['guest_name' => 'G ' . $u, 'content' => 'x']), ['show', 'edit']],
            'admin.menus' => [MenuItem::create(['menu_id' => $menu->id, 'title' => 'I ' . $u, 'url' => '/x']), ['edit']],
            'admin.guests' => [Guest::create(['first_name' => 'G', 'last_name' => $u, 'email' => 'g' . $u . '@example.test']), ['show', 'edit']],
            'admin.leads' => [$lead, ['show', 'edit']],
            'admin.bookings' => [$booking, ['show']],
            'admin.companies' => [Company::create(['name' => 'Co ' . $u]), ['edit']],
            'admin.documents' => [Document::create(['title' => 'D ' . $u, 'category' => 'Other']), ['show']],
            'admin.staff' => [$this->admin(['role' => 'staff']), ['edit']],
        ];
        foreach ($pages as $prefix => [$record, $actions]) {
            foreach ($actions as $action) {
                $name = "$prefix.$action";
                $html = $this->act($admin)->get(route($name, $record))->assertOk()->getContent();
                $this->assertSame(1, substr_count($html, 'class="ph-title"'), "$name: title");
                $this->assertSame(1, substr_count($html, 'class="ph-back"'), "$name: Back");
                $this->assertStringNotContainsString('bi-arrow-left me-1"></i>Back', $html, "$name has its own Back");
                $this->assertStringNotContainsString('← Back to', $html, "$name has its own Back");
            }
        }
    }

    public function test_back_goes_to_the_parent_and_keeps_saved_filters(): void
    {
        $h = PageHeader::for($this->admin(), 'admin.leads.create');
        $this->assertSame(route('admin.leads.index', ['restore' => 1]), $h['back']['url']);
        $this->assertSame('leads', $h['back']['label']);
        $this->assertSame(['CRM', 'Leads & enquiries'], array_column($h['crumbs'], 0));

        $sheet = PageHeader::for($this->admin(), 'admin.sheet-shifts.index');
        $this->assertSame(route('admin.section', 'client-sheet'), $sheet['back']['url']);   // a sidebar page: back to its section's grid
    }

    public function test_back_skips_a_parent_the_user_may_not_open(): void
    {
        $staff = $this->admin(['role' => 'staff', 'permissions' => ['dashboard.view', 'sheet_audit.view']]);
        $h = PageHeader::for($staff, 'admin.sheet-audit.index');
        $this->assertSame(route('admin.section', 'client-sheet'), $h['back']['url']);
        $this->assertNull(collect($h['crumbs'])->firstWhere(0, 'Daily Sheet')[1] ?? null);

        $this->assertNull(PageHeader::for($this->admin(), 'admin.dashboard')['back']);
    }

    public function test_back_from_a_section_page_leads_to_a_grid_of_only_what_the_user_may_open(): void
    {
        $staff = $this->admin(['role' => 'staff', 'permissions' => ['inventory_items.view']]);
        $this->act($staff)->get(route('admin.inventory.items.index'))->assertOk()
            ->assertSee('class="ph-back" title="Back to Inventory"', false);
        $this->act($staff)->get(route('admin.section', 'inventory'))->assertOk()
            ->assertSee(route('admin.inventory.items.index', ['restore' => 1]), false)
            ->assertDontSee(route('admin.inventory.suppliers.index', ['restore' => 1]), false);
        $this->act($staff)->get(route('admin.section', 'crm'))->assertRedirect();
        $this->act($staff)->get(route('admin.section', 'nothing'))->assertNotFound();
    }
}
