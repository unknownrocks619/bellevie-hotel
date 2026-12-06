<?php

namespace App\Services\Inventory;

use App\Models\InvSupplier;
use Illuminate\Support\Facades\DB;

/**
 * Imports suppliers from a CSV (Suppliers → Import). A supplier whose name is already in the system,
 * or earlier in the file (case and extra spaces ignored), is skipped. Any error and nothing is imported.
 */
class SupplierImporter
{
    public const COLUMNS = [
        'name' => 'Supplier name (required)',
        'contact_person' => 'Person you deal with',
        'phone' => 'Phone',
        'email' => 'Email',
        'tax_number' => 'Tax / PAN number',
        'currency' => 'Currency you buy in, e.g. USD or CDF (blank = hotel currency)',
        'address' => 'Address',
        'notes' => 'Notes',
    ];

    private const ALIASES = [
        'supplier' => 'name', 'supplier_name' => 'name', 'company' => 'name', 'contact' => 'contact_person',
        'mobile' => 'phone', 'telephone' => 'phone', 'e_mail' => 'email', 'pan' => 'tax_number', 'pan_number' => 'tax_number',
        'vat_number' => 'tax_number', 'tax_id' => 'tax_number', 'nif' => 'tax_number',
    ];

    /** @return array{created:int, skipped:string[]} */
    public function import(string $path): array
    {
        $rows = CsvReader::rows($path, self::ALIASES)['rows'];
        if (!$rows) {
            throw new ImportException(['The file has no rows under the header.']);
        }
        if (!array_key_exists('name', $rows[0])) {
            throw new ImportException(['The file needs a "name" column. Download the template to see the columns.']);
        }

        $known = InvSupplier::pluck('name')->mapWithKeys(fn ($n) => [CsvReader::norm($n) => true])->all();
        $errors = $skipped = $new = [];
        foreach ($rows as $r) {
            $n = $r['_row'];
            $name = CsvReader::clean($r['name'] ?? '');
            if ($name === '') {
                $errors[] = "Row {$n}: name is missing.";
                continue;
            }
            if (isset($known[CsvReader::norm($name)])) {
                $skipped[] = "Row {$n}: {$name} is already in the system or earlier in the file.";
                continue;
            }
            $email = CsvReader::clean($r['email'] ?? '');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Row {$n}: email \"{$email}\" is not valid.";
                continue;
            }
            $currency = strtoupper(CsvReader::clean($r['currency'] ?? ''));
            if ($currency !== '' && !isset(ExchangeRates::CURRENCIES[$currency])) {
                $errors[] = "Row {$n}: currency \"{$currency}\" must be one of " . implode(', ', array_keys(ExchangeRates::CURRENCIES)) . '.';
                continue;
            }
            $known[CsvReader::norm($name)] = true;
            $new[] = [
                'name' => mb_substr($name, 0, 255), 'contact_person' => CsvReader::clean($r['contact_person'] ?? '') ?: null,
                'phone' => mb_substr(CsvReader::clean($r['phone'] ?? ''), 0, 50) ?: null, 'email' => $email ?: null,
                'pan_number' => mb_substr(CsvReader::clean($r['tax_number'] ?? ''), 0, 50) ?: null,
                'currency' => $currency !== '' && $currency !== app(ExchangeRates::class)->home() ? $currency : null,
                'address' => mb_substr(CsvReader::clean($r['address'] ?? ''), 0, 255) ?: null,
                'notes' => mb_substr(trim((string) ($r['notes'] ?? '')), 0, 2000) ?: null, 'is_active' => true,
            ];
        }
        if ($errors) {
            throw new ImportException($errors);
        }
        DB::transaction(fn () => array_map(fn ($s) => InvSupplier::create($s), $new));
        return ['created' => count($new), 'skipped' => $skipped];
    }
}
