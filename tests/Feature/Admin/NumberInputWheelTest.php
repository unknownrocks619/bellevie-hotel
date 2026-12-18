<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Turning the mouse wheel over a focused number box must scroll the page, not change the number. One script
 * (`partials/no-wheel-number`) in the two master layouts covers every admin and public page; no page includes it itself.
 */
class NumberInputWheelTest extends TestCase
{
    use DatabaseTransactions;

    private const MARK = '__noWheelNumber';

    public function test_every_admin_page_gets_it_from_the_admin_layout(): void
    {
        $admin = User::create(['name' => 'W ' . uniqid(), 'email' => uniqid('w') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);

        foreach (['admin.leads.create', 'admin.leads.index', 'admin.bookings.index'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk()->assertSee(self::MARK, false);
        }
    }

    public function test_the_public_site_gets_it_from_the_site_layout(): void
    {
        $this->get(route('home'))->assertOk()->assertSee(self::MARK, false);
    }

    public function test_no_page_includes_it_on_its_own(): void
    {
        // Only layouts include the partial: a page that did would be a second copy of the listener.
        $viewsDir = resource_path('views');
        $includers = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsDir)) as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php') && str_contains(file_get_contents($file->getPathname()), "partials.no-wheel-number")) {
                $includers[] = str_replace('\\', '/', substr($file->getPathname(), strlen($viewsDir) + 1));
            }
        }
        sort($includers);

        // The admin and site master layouts, plus the page builder (a standalone editor page with its own number boxes, no layout).
        $this->assertSame(['admin/builder/editor.blade.php', 'layouts/admin.blade.php', 'layouts/app.blade.php'], $includers);
    }
}
