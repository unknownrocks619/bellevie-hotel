<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Puts every company (deleted ones too) on "Collated and individual" invoicing. A company with no collation due day gets
 * the usual one (5), as the company form does. The old choices are kept in a setting so a rollback can put them back.
 */
return new class extends Migration
{
    private const BACKUP = 'company_invoicing_before_2026_12_26';

    public function up(): void
    {
        DB::transaction(function () {
            $companies = DB::table('companies')
                ->where(fn ($q) => $q->where('invoice_type', '!=', 'collate_individual')->orWhereNull('collate_day'))
                ->get(['id', 'invoice_type', 'collate_day']);
            if ($companies->isEmpty()) {
                return;
            }

            DB::table('settings')->updateOrInsert(['key' => self::BACKUP], [
                'value'      => $companies->toJson(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($companies as $company) {
                DB::table('companies')->where('id', $company->id)->update([
                    'invoice_type' => 'collate_individual',
                    'collate_day'  => $company->collate_day ?? 5,
                ]);
            }
        });
    }

    /** Only companies still on "Collated and individual" are put back: a later choice by staff is left alone. */
    public function down(): void
    {
        DB::transaction(function () {
            $before = json_decode((string) DB::table('settings')->where('key', self::BACKUP)->value('value'), true) ?: [];

            foreach ($before as $company) {
                DB::table('companies')->where('id', $company['id'])->where('invoice_type', 'collate_individual')->update([
                    'invoice_type' => $company['invoice_type'],
                    'collate_day'  => $company['collate_day'],
                ]);
            }
            DB::table('settings')->where('key', self::BACKUP)->delete();
        });
    }
};
