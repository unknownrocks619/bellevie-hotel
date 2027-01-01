<?php

namespace App\Mail;

use App\Models\Eng\Job;
use App\Support\EngineeringUi;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "A problem was reported", to whoever looks after Engineering. No costs or serial numbers: an inbox is not the app. */
class EngineeringReportMail extends Mailable
{
    public function __construct(public Job $job, public int $photos = 0) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Problem reported: ' . EngineeringUi::jobWhere($this->job) . ', ' . $this->job->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.engineering-report');
    }
}
