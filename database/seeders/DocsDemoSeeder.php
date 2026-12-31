<?php

namespace Database\Seeders;

use Database\Seeders\DocsDemo\Bookings;
use Database\Seeders\DocsDemo\Catalog;
use Database\Seeders\DocsDemo\CoreData;
use Database\Seeders\DocsDemo\Crm;
use Database\Seeders\DocsDemo\Demo;
use Database\Seeders\DocsDemo\DoorCards;
use Database\Seeders\DocsDemo\Engineering;
use Database\Seeders\DocsDemo\Extras;
use Database\Seeders\DocsDemo\Inventory;
use Database\Seeders\DocsDemo\People;
use Database\Seeders\DocsDemo\Sheet;
use Database\Seeders\DocsDemo\Website;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Obviously fictional data for the admin docs screenshots. Refuses to run anywhere but the demo database. */
class DocsDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!str_ends_with((string) DB::getDatabaseName(), '_docs_demo')) {
            throw new RuntimeException('DocsDemoSeeder only runs on a *_docs_demo database.');
        }

        // Anything the app would draw at random (booking references, tokens) comes out the same on every run.
        $drawn = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$drawn) {
            $drawn++;
            $out = '';
            for ($i = 0; strlen($out) < $length; $i++) {
                $out .= preg_replace('/[^A-Za-z0-9]/', '', base64_encode(hash('sha256', "docs-demo-{$drawn}-{$i}", true)));
            }

            return substr($out, 0, $length);
        });

        $demo = new Demo();
        // Order matters: later parts use the records of earlier ones.
        foreach ([CoreData::class, Catalog::class, People::class, Bookings::class, Crm::class, Sheet::class, DoorCards::class, Inventory::class, Website::class, Extras::class, Engineering::class] as $part) {
            $this->command?->getOutput()->writeln('  ' . class_basename($part));
            (new $part($demo))->run();
        }
        Str::createRandomStringsNormally();
    }
}
