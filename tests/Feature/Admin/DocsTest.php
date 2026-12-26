<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Docs;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Help & docs: each person sees only the articles, parts and pictures their permissions allow.
 * The gating is tested on small made-up articles, so it doesn't move when the real ones are rewritten.
 */
class DocsTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/docs-' . uniqid());
        File::ensureDirectoryExists("{$this->dir}/articles");
        File::ensureDirectoryExists("{$this->dir}/screenshots");

        $this->article('guests-help', 'Guests', 'CRM', 'route:admin.guests.index', 'admin.guests.*', <<<'MD'
        ## What it is for

        The list of guests. ![Guest list](shot:guests-list)

        See also [Companies](doc:companies-help) and [the guest list](doc:guests-help).

        ## How to delete a guest

        ::: if perm:guests.delete "How to delete a guest"
        Press the zanzibar button.

        ![The delete box](shot:guests-delete)
        :::

        ## Problems and fixes

        ### Why is a guest missing?

        The search only looks at names. <script>alert(1)</script>
        MD);

        $this->article('companies-help', 'Companies', 'CRM', 'route:admin.companies.index', 'admin.companies.*', <<<'MD'
        ## What it is for

        Companies and their xylophone discounts.

        ![Company list](shot:companies-list)
        MD);

        foreach (['guests-list', 'guests-delete', 'companies-list', 'stray'] as $shot) {
            File::put("{$this->dir}/screenshots/$shot.webp", 'RIFF....WEBP');
        }
        Docs::useDirectory($this->dir);
    }

    protected function tearDown(): void
    {
        Docs::useDirectory(null);
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function article(string $slug, string $title, string $group, string $access, string $pages, string $body): void
    {
        File::put("{$this->dir}/articles/$slug.md", "---\ntitle: $title\ngroup: $group\norder: 10\nicon: bi-people\nsummary: About $title.\naccess: $access\npages: $pages\n---\n\n$body\n");
    }

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'D ' . uniqid(), 'email' => uniqid('docs') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function open(User $user, string $url)
    {
        return $this->actingAs($user)->withSession([TwoFactor::SESSION => $user->id])->get($url);
    }

    public function test_the_index_lists_only_the_articles_the_user_may_open(): void
    {
        $this->open($this->user(['guests.view']), route('admin.docs.home'))->assertOk()
            ->assertSee(route('admin.docs.show', 'guests-help'))
            ->assertDontSee(route('admin.docs.show', 'companies-help'));

        $this->open($this->user([], 'super_admin'), route('admin.docs.home'))->assertOk()
            ->assertSee(route('admin.docs.show', 'guests-help'))
            ->assertSee(route('admin.docs.show', 'companies-help'));
    }

    public function test_an_article_of_a_section_the_user_cannot_open_is_refused_by_address(): void
    {
        $user = $this->user(['guests.view']);

        $this->open($user, route('admin.docs.show', 'companies-help'))->assertForbidden()->assertDontSee('xylophone');
        $this->open($user, route('admin.docs.show', 'no-such-article'))->assertNotFound();
    }

    public function test_a_part_the_user_may_not_do_is_a_locked_line_without_its_steps_or_pictures(): void
    {
        $this->open($this->user(['guests.view']), route('admin.docs.show', 'guests-help'))->assertOk()
            ->assertSee('Not on your account')
            ->assertSee('Delete (Guests)')
            ->assertDontSee('zanzibar')
            ->assertDontSee('guests-delete')
            ->assertSee('guests-list')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee(route('admin.docs.show', 'companies-help'));

        $this->open($this->user(['guests.view', 'guests.delete']), route('admin.docs.show', 'guests-help'))->assertOk()
            ->assertSee('zanzibar')
            ->assertSee('guests-delete')
            ->assertDontSee('Not on your account');
    }

    public function test_pictures_are_served_only_to_someone_whose_article_shows_them(): void
    {
        $shot = fn (string $article, string $name) => route('admin.docs.shot', [$article, $name]);
        $viewer = $this->user(['guests.view']);

        $this->open($viewer, $shot('guests-help', 'guests-list'))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->open($viewer, $shot('guests-help', 'guests-delete'))->assertForbidden();
        $this->open($viewer, $shot('companies-help', 'companies-list'))->assertForbidden();
        // Another article's picture can't be fetched through one of yours, nor a file no article shows.
        $this->open($viewer, $shot('guests-help', 'companies-list'))->assertForbidden();
        $this->open($viewer, $shot('guests-help', 'stray'))->assertForbidden();

        $super = $this->user([], 'super_admin');
        $this->open($super, $shot('guests-help', 'guests-delete'))->assertOk();
        $this->open($super, $shot('companies-help', 'companies-list'))->assertOk();
    }

    public function test_a_signed_out_visitor_gets_nothing(): void
    {
        $this->get(route('admin.docs.home'))->assertRedirect();
        $this->get(route('admin.docs.shot', ['guests-help', 'guests-list']))->assertRedirect();
    }

    public function test_search_never_reaches_text_the_user_may_not_read(): void
    {
        $viewer = $this->user(['guests.view']);

        $this->assertSame([], Docs::search($viewer, 'xylophone'));
        $this->assertSame([], Docs::search($viewer, 'zanzibar'));
        $this->assertSame('guests-help', Docs::search($viewer, 'guest missing')[0]['article']['slug']);
        $this->assertSame('guests-help', Docs::search($this->user(['guests.view', 'guests.delete']), 'zanzibar')[0]['article']['slug']);
        $this->assertSame('companies-help', Docs::search($this->user([], 'super_admin'), 'xylophone')[0]['article']['slug']);

        $this->open($viewer, route('admin.docs.home', ['q' => 'xylophone']))->assertOk()
            ->assertDontSee(route('admin.docs.show', 'companies-help'));
    }

    public function test_the_header_help_button_opens_the_article_of_the_page_only_when_allowed(): void
    {
        $this->assertSame('guests-help', Docs::forPage($this->user(['guests.view']), 'admin.guests.index')['slug']);
        $this->assertNull(Docs::forPage($this->user(['guests.view']), 'admin.companies.index'));

        $this->open($this->user(['guests.view']), route('admin.guests.index'))->assertOk()
            ->assertSee(route('admin.docs.show', 'guests-help'))
            ->assertSee(route('admin.docs.home'));   // the book button in the sidebar
    }

    // ---- the real articles ----

    public function test_every_real_article_is_complete_and_names_only_things_that_exist(): void
    {
        Docs::useDirectory(null);
        $articles = Docs::all();
        $this->assertGreaterThan(70, count($articles));
        $used = [];

        foreach ($articles as $slug => $a) {
            $this->assertContains($a['group'], Docs::GROUPS, $slug);
            $this->assertNotSame('', $a['summary'], "$slug has no summary");

            $text = Docs::body($a);
            preg_match_all('/^:::\s*if\s+(.+?)\s+".*"\s*$/m', $text, $gates);
            foreach ([$a['access'], ...$gates[1]] as $gate) {
                foreach (preg_split('/[|&]/', $gate) as $one) {
                    $this->assertGateExists(trim($one), "$slug: $gate");
                }
            }
            $this->assertSame(preg_match_all('/^:::\s*if\s/m', $text), preg_match_all('/^:::\s*$/m', $text), "$slug has an unclosed block");

            preg_match_all('/\]\(shot:([^)]+)\)/', $text, $shots);
            foreach ($shots[1] as $shot) {
                $this->assertFileExists(Docs::shotPath($shot), "$slug: picture $shot is missing");
                $used[$shot] = true;
            }
            preg_match_all('/\]\(doc:([a-z0-9-]+)/', $text, $links);
            foreach ($links[1] as $to) {
                $this->assertArrayHasKey($to, $articles, "$slug links to $to");
            }
        }

        $files = array_map(fn ($f) => basename($f, '.webp'), glob(Docs::directory() . '/screenshots/*.webp'));
        $this->assertSame([], array_values(array_diff($files, array_keys($used))), 'pictures that no article shows');
    }

    private function assertGateExists(string $gate, string $where): void
    {
        [$kind, $value] = array_pad(explode(':', $gate, 2), 2, '');
        match ($kind) {
            'any', 'super' => $this->assertSame('', $value, $where),
            'route' => $this->assertTrue(Route::has($value) && (Permissions::isAlwaysAllowed($value) || Permissions::isSuperAdminOnly($value) || Permissions::forRoute($value)), $where),
            'perm' => $this->assertContains($value, Permissions::all(), $where),
            'history' => $this->assertTrue($value === '*' || isset(Permissions::modules()[$value]), $where),
            'settings' => $this->assertArrayHasKey($value, \App\Support\SettingsSections::SECTIONS, $where),
            'card' => $this->assertArrayHasKey(explode('.', $value)[0], \App\Support\SettingsSections::CARDS, $where),
            default => $this->fail("unknown gate $where"),
        };
    }

    public function test_every_page_of_the_menu_has_a_help_article(): void
    {
        Docs::useDirectory(null);
        $super = $this->user([], 'super_admin');
        $routes = array_merge(
            array_map(fn ($l) => $l[7] ?? $l[0], array_merge(...array_values(\App\Support\AdminNav::SECTIONS))),
            array_column(\App\Support\SheetNav::LINKS, 0),
            array_column(\App\Support\InventoryNav::LINKS, 0),
            ['admin.dashboard', 'admin.profile.edit'],
        );

        $without = array_values(array_filter($routes, fn ($r) => !Docs::forPage($super, $r)));
        $this->assertSame([], $without);
    }

    public function test_a_super_admin_can_open_every_real_article(): void
    {
        Docs::useDirectory(null);
        $super = $this->user([], 'super_admin');
        foreach (array_keys(Docs::all()) as $slug) {
            $this->open($super, route('admin.docs.show', $slug))->assertOk()->assertDontSee('Not on your account')->assertDontSee(':::');
        }
    }

    public function test_a_front_desk_account_sees_no_owner_only_articles(): void
    {
        Docs::useDirectory(null);
        $desk = $this->user(['dashboard.view', 'sheet.view', 'sheet.create']);
        $seen = array_keys(Docs::forUser($desk));

        $this->assertContains('daily-sheet', $seen);
        $this->assertContains('signing-in', $seen);
        foreach (['staff', 'settings-email', 'settings-security', 'amount-changes', 'purchase-orders', 'leads'] as $slug) {
            $this->assertNotContains($slug, $seen);
            $this->open($desk, route('admin.docs.show', $slug))->assertForbidden();
        }
    }
}
