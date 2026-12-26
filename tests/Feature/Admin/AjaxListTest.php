<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;

/** Every list page's filter form asks to be updated in place (public/js/ajax-lists.js). */
class AjaxListTest extends TestCase
{
    public function test_list_filter_forms_are_marked_and_the_script_is_loaded(): void
    {
        $lists = ['bookings/index', 'invoices/index', 'leads/index', 'guests/index', 'rooms/index', 'documents/index', 'companies/index',
            'transactions/_panel', 'inventory/items/index', 'inventory/suppliers/index', 'inventory/stock/index', 'sheet/companies'];
        foreach ($lists as $view) {
            $this->assertStringContainsString('<form data-ajax-list', file_get_contents(resource_path("views/admin/{$view}.blade.php")), $view);
        }
        $this->assertStringContainsString('js/ajax-lists.js', file_get_contents(resource_path('views/layouts/admin.blade.php')));
    }
}
