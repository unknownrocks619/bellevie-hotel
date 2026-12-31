<?php

namespace Tests\Feature\Engineering;

use App\Services\TwoFactor;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Feature\Inventory\InventoryTestCase;

/**
 * The machine picker of "Report a problem" lives in the page's script: the script of the rendered page is run with Node,
 * against a stand-in for the few things of the page it touches.
 */
class ReportPickerScriptTest extends InventoryTestCase
{
    public function test_choosing_another_room_replaces_the_machines_of_the_one_before(): void
    {
        $node = (new ExecutableFinder())->find('node');
        if (!$node) {
            $this->markTestSkipped('Node.js is not installed.');
        }
        $admin = $this->superAdmin();
        $page = $this->actingAs($admin)->withSession([TwoFactor::SESSION => $admin->id])
            ->get(route('admin.engineering.report.create'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<script>\s*(/\* Engineering:.*?)</script>~s', $page, $found));

        $run = new Process([$node]);
        $run->setInput(self::STAND_IN . $found[1] . self::CHOOSE);
        $run->mustRun();

        $this->assertSame([
            ['Air conditioner', 'Something not listed'],
            ['Television', 'Something not listed'],
            ['Something not listed'],   // a room with no machine
            ['Something not listed'],   // "Somewhere else…"
        ], json_decode($run->getOutput(), true));
    }

    /** A document with one form: the "Room or place" picker and the machine picker. */
    private const STAND_IN = <<<'JS'
    const handlers = [];
    globalThis.document = { addEventListener: (n, f) => { if (n === 'change') handlers.push(f); }, querySelectorAll: () => [], querySelector: () => null };
    globalThis.window = { addEventListener() {} };
    globalThis.Option = class { constructor(text, value) { this.text = text; this.value = String(value); } };
    const machine = {
        options: [new Option('Something not listed', '')], selectedIndex: 0, dataset: { engMachines: '/machines' },
        get length() { return this.options.length; }, set length(n) { this.options.length = n; },
        add(option, before) { const i = this.options.indexOf(before); this.options.splice(i < 0 ? this.options.length : i, 0, option); },
        remove(i) { this.options.splice(i, 1); },
    };
    const lists = { 'room:1': [{ id: 11, label: 'Air conditioner' }], 'room:2': [{ id: 22, label: 'Television' }] };
    globalThis.fetch = url => Promise.resolve({ ok: true, json: () => Promise.resolve(lists[decodeURIComponent(url.split('where=')[1])] || []) });
    const where = { value: '', matches: s => s === 'select[data-eng-where]', form: { querySelector: s => s === 'select[data-eng-machines]' ? machine : null } };

    JS;

    private const CHOOSE = <<<'JS'

    (async () => {
        const seen = [];
        for (const value of ['room:1', 'room:2', 'room:3', 'new']) {
            where.value = value;
            handlers.forEach(f => f({ target: where }));
            await new Promise(done => setTimeout(done, 0));
            seen.push(machine.options.map(o => o.text));
        }
        console.log(JSON.stringify(seen));
    })();
    JS;
}
