<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayPerson;
use App\Services\Sheet\StayPeople;
use App\Support\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The other people in a guest's room, from the guest panel. */
class StayPersonController extends Controller
{
    use ReturnsToSheet;

    public function __construct(private StayPeople $people) {}

    public function store(Request $request, Stay $stay)
    {
        $data = $this->validated($request);
        if (!is_array($data)) {
            return $this->backToSheet($request, $stay)->with('error', $data);
        }
        if ($stay->people()->count() >= 19) {
            return $this->backToSheet($request, $stay)->with('error', 'A room takes at most 20 people.');
        }
        try {
            $person = $this->people->add($stay, $data);
        } catch (ValidationException $e) {
            return $this->backToSheet($request, $stay)->with('error', collect($e->errors())->flatten()->first());
        }

        return $this->backToSheet($request, $stay)->with('success', "{$person->displayName()} added to room {$stay->room->number}.");
    }

    public function update(Request $request, Stay $stay, StayPerson $person)
    {
        abort_unless($person->stay_id === $stay->id, 404);
        Contact::keep($request, $person, ['email', 'phone']);
        $data = $this->validated($request);
        if (!is_array($data)) {
            return $this->backToSheet($request, $stay)->with('error', $data);
        }
        $this->people->update($person, $data);

        return $this->backToSheet($request, $stay)->with('success', 'Saved.');
    }

    public function destroy(Request $request, Stay $stay, StayPerson $person)
    {
        abort_unless($person->stay_id === $stay->id, 404);
        $name = $person->displayName();
        $this->people->remove($person);

        return $this->backToSheet($request, $stay)->with('success', "{$name} removed from this room.");
    }

    /** @return array<string, mixed>|string the values, or the first error */
    private function validated(Request $request): array|string
    {
        $v = Validator::make($request->all(), [
            'guest_id' => ['nullable', 'integer', 'exists:guests,id'],
            'initials' => ['nullable', 'string', 'max:20'],
            'name'     => ['required', 'string', 'max:160'],
            'email'    => ['nullable', 'email', 'max:255'],
            'phone'    => ['nullable', 'string', 'max:40'],
        ]);

        return $v->fails() ? $v->errors()->first() : $v->validated();
    }
}
