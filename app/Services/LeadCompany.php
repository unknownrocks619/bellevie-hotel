<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Lead;
use App\Models\Setting;

/**
 * Ties a lead to the Company it is for. `leads.organization` stays the text staff see and type; `leads.company_id` says which
 * company record that text is, so the company's account page can gather everything about the client.
 *
 *  - The Organization picker sends the company it was picked from (`company_id`). It counts only while the text still is that
 *    company's name or legal name; once the text is changed, the link is dropped.
 *  - Typed text that is exactly one company's name or legal name (case and spaces ignored) is linked too.
 *  - Anything else stays plain text, as before. "Create company from this lead" turns it into a company.
 */
class LeadCompany
{
    /** The company an organization text (and the id the picker sent, if any) stands for, or null. */
    public function resolve(?string $organization, int|string|null $pickedId = null): ?Company
    {
        $key = mb_strtolower(trim((string) $organization));
        if ($key === '') {
            return null;
        }

        if ($pickedId && ($picked = Company::find((int) $pickedId)) && $this->named($picked, $key)) {
            return $picked;
        }

        $matches = Company::query()
            ->where(fn ($q) => $q->whereRaw('LOWER(TRIM(name)) = ?', [$key])->orWhereRaw('LOWER(TRIM(legal_name)) = ?', [$key]))
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function named(Company $c, string $key): bool
    {
        return in_array($key, [mb_strtolower(trim((string) $c->name)), mb_strtolower(trim((string) $c->legal_name))], true);
    }

    /**
     * The organization type is copied from the company onto the lead (never read through the link), so changing the company later
     * does not rewrite its leads. Only fills a lead that has no type of its own; a type staff chose is never replaced.
     */
    public function copyType(Lead $lead, Company $company): void
    {
        if (blank($lead->organization_type) && filled($company->organization_type)) {
            $lead->organization_type = $company->organization_type;
        }
    }

    /** Link a lead that has no company yet when its organization text is exactly one company's name (website and imported leads). */
    public function autoLink(Lead $lead): void
    {
        if ($lead->company_id || trim((string) $lead->organization) === '') {
            return;
        }
        if ($company = $this->resolve($lead->organization)) {
            $lead->company_id = $company->id;
            $this->copyType($lead, $company);
            $lead->saveQuietly();
        }
    }

    /**
     * Make a company from the lead's organization and contact details and link the lead to it. When a company of that name
     * already exists, the lead is linked to it instead. Returns [company, created], or null when the lead has no organization
     * or the name is ambiguous.
     *
     * @return array{0: Company, 1: bool}|null
     */
    public function createFromLead(Lead $lead, ?int $userId = null): ?array
    {
        $name = trim((string) $lead->organization);
        if ($name === '') {
            return null;
        }

        if ($existing = $this->resolve($name)) {
            $lead->forceFill(['company_id' => $existing->id]);
            $this->copyType($lead, $existing);
            $lead->save();
            $lead->log('system', "Linked to the company {$existing->name}.");

            return [$existing, false];
        }

        // Two companies answer to this name (a legal name equals another's name): staff must pick the right one by hand.
        if (Company::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->exists()) {
            return null;
        }

        $company = new Company([
            'name'         => $name,
            'organization_type' => $lead->organization_type,
            'tax_number'   => $lead->tax_number,
            'address'      => $lead->address,
            'country'      => Setting::get('hotel_country'),
            'contact_name' => $lead->contact_name,
            'email'        => $lead->email,
            'phone'        => $lead->phone,
            'invoice_type' => 'individual',
            'collate_day'  => Company::DEFAULT_COLLATE_DAY,
            'is_active'    => true,
        ]);
        $company->created_by = $userId;
        $company->save();

        $lead->forceFill(['company_id' => $company->id])->save();
        $lead->log('system', "Company {$company->name} created from this lead and linked.");

        return [$company, true];
    }
}
