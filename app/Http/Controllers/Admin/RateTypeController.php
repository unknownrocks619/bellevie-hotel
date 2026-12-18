<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\RateType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Settings → Leads → Rate types: the named discounts a proposal is offered at (AJAX, saved as soon as a row changes).
 * Every action needs the "Manage rate types" extra of the Settings module (App\Support\Permissions). Deleting a rate type is safe:
 * proformas and proposals keep their own copy of its name and percentage.
 */
class RateTypeController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->assertUniqueName($data['name'], null);

        $rate = RateType::create($data + ['sort_order' => (int) RateType::max('sort_order') + 1]);

        return response()->json(['ok' => true, 'message' => "Rate type “{$rate->name}” added.", 'row' => $this->row($rate)]);
    }

    public function update(Request $request, RateType $rateType): JsonResponse
    {
        $data = $this->validated($request);
        $this->assertUniqueName($data['name'], $rateType->id);
        $rateType->update($data);

        return response()->json(['ok' => true, 'message' => "Rate type “{$rateType->name}” saved.", 'row' => $this->row($rateType)]);
    }

    public function destroy(RateType $rateType): JsonResponse
    {
        $name = $rateType->name;
        $rateType->delete();

        return response()->json(['ok' => true, 'message' => "Rate type “{$name}” deleted."]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'             => ['required', 'string', 'max:80'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'suggested_for'    => ['nullable', 'array'],
            'suggested_for.*'  => ['string', Rule::in(array_keys(Lead::ORGANIZATION_TYPES))],
        ], [
            'discount_percent.required' => 'Enter the discount, 0 for none.',
            'discount_percent.numeric'  => 'The discount must be a number.',
            'discount_percent.max'      => 'The discount cannot be more than 100%.',
        ]);

        return [
            'name'             => trim($data['name']),
            'discount_percent' => round((float) $data['discount_percent'], 2),
            'suggested_for'    => array_values(array_unique($data['suggested_for'] ?? [])),
        ];
    }

    private function assertUniqueName(string $name, ?int $ignore): void
    {
        $taken = RateType::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => "There is already a rate type called “{$name}”."]);
        }
    }

    private function row(RateType $r): array
    {
        return ['id' => $r->id, 'name' => $r->name, 'percent' => (float) $r->discount_percent, 'suggested_for' => $r->suggested_for ?? [], 'label' => $r->label()];
    }
}
