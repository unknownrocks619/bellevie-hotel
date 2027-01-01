<?php

namespace App\Services\Engineering;

use App\Mail\EngineeringReportMail;
use App\Models\Eng\Job;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** The email about a new problem, to the address in Engineering setup. A mail server that is down never costs the report. */
class ReportAlert
{
    public static function send(Job $job): void
    {
        if (!$to = EngineeringSettings::reportEmail()) {
            return;
        }
        try {
            Mail::to($to)->send(new EngineeringReportMail($job->loadMissing('room', 'asset', 'reporter'), $job->photos()->count()));
        } catch (\Throwable $e) {
            Log::error('Engineering report email failed', ['job' => $job->id, 'error' => $e->getMessage()]);
        }
    }
}
