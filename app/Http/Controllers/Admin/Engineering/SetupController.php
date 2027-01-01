<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Setting;
use App\Services\Engineering\EngineeringSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Engineering setup: the list of faults, how early warranties and regular checks are warned about, and who is emailed. */
class SetupController extends EngineeringController
{
    public function index()
    {
        return view('admin.engineering.setup', [
            'faults' => EngineeringSettings::faults(),
            'warrantyDays' => EngineeringSettings::warrantyNoticeDays(),
            'checkDays' => EngineeringSettings::checkNoticeDays(),
            'reportEmail' => (string) Setting::get(EngineeringSettings::REPORT_EMAIL),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'faults' => 'required|string|max:4000',
            'warranty_notice_days' => 'required|integer|min:0|max:365',
            'check_notice_days' => 'required|integer|min:0|max:90',
            'report_email' => 'nullable|email|max:190',
        ], [
            'faults.required' => 'Keep at least one kind of problem in the list.',
            'report_email.email' => 'Type one email address, or leave it empty.',
        ]);

        // one per line; the job keeps the fault in 80 characters
        $faults = collect(preg_split('/\R/', $data['faults']))
            ->map(fn ($f) => trim(mb_substr(trim($f), 0, 80)))->filter(fn ($f) => $f !== '')
            ->unique(fn ($f) => mb_strtolower($f))->values();
        if ($faults->isEmpty()) {
            throw ValidationException::withMessages(['faults' => 'Keep at least one kind of problem in the list.']);
        }

        Setting::set(EngineeringSettings::FAULTS, json_encode($faults->all(), JSON_UNESCAPED_UNICODE), EngineeringSettings::GROUP);
        Setting::set(EngineeringSettings::WARRANTY_NOTICE, (string) $data['warranty_notice_days'], EngineeringSettings::GROUP);
        Setting::set(EngineeringSettings::CHECK_NOTICE, (string) $data['check_notice_days'], EngineeringSettings::GROUP);
        Setting::set(EngineeringSettings::REPORT_EMAIL, (string) ($data['report_email'] ?? ''), EngineeringSettings::GROUP);

        return redirect()->route('admin.engineering.setup.index')->with('success', 'Engineering setup saved.');
    }
}
