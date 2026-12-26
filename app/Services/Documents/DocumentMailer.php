<?php

namespace App\Services\Documents;

use App\Models\Document;
use App\Models\DocumentEmail;
use App\Models\DocumentRequest;
use App\Models\DocumentSignature;
use App\Models\EmailTemplate;
use App\Models\MailAccount;
use App\Models\User;
use App\Services\SentFolderCopy;
use App\Support\MailCc;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Emails for documents: the signing link + the 6-digit code (two separate emails), the PDF as an attachment,
 * and the signed copy. Stored copies (DocumentEmail) never contain the code or the signing link; the code is
 * also masked in the Sent-folder copy (SentFolderCopy::maskNext).
 */
class DocumentMailer
{
    public const MASK = '••••••';
    public const LINK_HIDDEN = '#link-hidden';

    /** Template key per email kind. */
    public const TEMPLATES = [
        'sign_link'   => 'document_sign_request',
        'sign_code'   => 'document_sign_code',
        'attachment'  => 'document_attachment',
        'signed_copy' => 'document_signed',
    ];

    public function __construct(private DocumentFiles $files) {}

    /** Subject and body of a kind's template with the document's shortcodes filled in (send-time ones kept). */
    public function draft(Document $doc, string $kind, ?User $user = null, ?\Carbon\CarbonInterface $expires = null): array
    {
        $t = EmailTemplate::where('key', self::TEMPLATES[$kind])->first();
        $data = EmailTemplate::dataForDocument($doc, $user, $expires);
        $subject = $t?->subject ?? $doc->title;
        $body = $t?->body ?? ($kind === 'sign_code' ? "Your code:\n\n[sign_code]" : ($kind === 'sign_link' ? "Please sign {$doc->title}.\n\n[sign_button]" : "Please find {$doc->title} attached."));

        return [
            'subject' => EmailTemplate::replaceShortcodes($subject, $data),
            'body'    => EmailTemplate::replaceShortcodes($body, $data),
        ];
    }

    public function render(Document $doc, string $kind, string $subject, string $body, ?string $signUrl = null, ?string $code = null): string
    {
        $body = str_replace('[sign_link]', $signUrl ?? self::LINK_HIDDEN, $body);

        return view('emails.document', [
            'kind' => $kind, 'subject' => $subject, 'bodyText' => $body, 'documentTitle' => $doc->title,
            'signUrl' => $signUrl ?? self::LINK_HIDDEN, 'code' => $code ?? self::MASK,
        ])->render();
    }

    /**
     * Email the signing link, then the code in a second email. Earlier requests stop working.
     * $data: to, subject, body (the link email as edited in the composer).
     */
    public function sendLink(Document $doc, User $by, ?MailAccount $account, array $data): DocumentRequest
    {
        $version = $doc->currentVersion;
        if (!$version || !$version->boxes()) {
            throw new \DomainException('Mark at least one signature box before sending a signing link.');
        }
        $token = Str::random(64);
        $code = DocumentRequest::newCode();
        $expires = now()->addDays(Document::linkDays());
        $url = route('documents.sign.show', $token);

        return DB::transaction(function () use ($doc, $by, $account, $data, $version, $token, $code, $expires, $url) {
            $doc->closeActiveRequests('replaced');
            $req = $doc->requests()->create([
                'version_id' => $version->id, 'method' => 'link', 'to_email' => $data['to'], 'mail_account_id' => $account?->id,
                'sent_by' => $by->id, 'token_hash' => hash('sha256', $token), 'code' => $code, 'expires_at' => $expires, 'status' => 'active',
            ]);

            // 1. The link. The link and the code together are enough to sign, so both go to the signer only.
            $linkHtml = $this->render($doc, 'sign_link', $data['subject'], $data['body'], $url);
            $meta = $this->deliver($account, $data['to'], $data['subject'], $linkHtml, signerOnly: true);
            $this->store($doc, $req, 'sign_link', $data['to'], $meta, $data['subject'], $data['body'], $this->render($doc, 'sign_link', $data['subject'], $data['body']), $by);

            // 2. The code, in its own email. The Sent-folder copy shows "••••••".
            $c = $this->draft($doc, 'sign_code', $by, $expires);
            $codeHtml = $this->render($doc, 'sign_code', $c['subject'], $c['body'], null, $code);
            $meta = $this->deliver($account, $data['to'], $c['subject'], $codeHtml, [], [$code => self::MASK], signerOnly: true);
            $this->store($doc, $req, 'sign_code', $data['to'], $meta, $c['subject'], $c['body'], $this->render($doc, 'sign_code', $c['subject'], $c['body']), $by);

            $doc->update(['status' => 'sent', 'signer_email' => $data['to']]);
            $doc->lead?->log('system', "Sent “{$doc->title}” for signature to {$data['to']} (signing link).", ['document_id' => $doc->id]);

            return $req;
        });
    }

    /** Email the current PDF as an attachment; the signed copy comes back on paper. */
    public function sendAttachment(Document $doc, User $by, ?MailAccount $account, array $data): DocumentRequest
    {
        $version = $doc->currentVersion ?? throw new \DomainException('Upload the PDF first.');
        $pdf = $this->files->fetch($version->public_id);

        return DB::transaction(function () use ($doc, $by, $account, $data, $version, $pdf) {
            $doc->closeActiveRequests('replaced');
            $req = $doc->requests()->create([
                'version_id' => $version->id, 'method' => 'attachment', 'to_email' => $data['to'], 'mail_account_id' => $account?->id,
                'sent_by' => $by->id, 'status' => 'active',
            ]);
            $html = $this->render($doc, 'attachment', $data['subject'], $data['body']);
            $meta = $this->deliver($account, $data['to'], $data['subject'], $html, [[$pdf, $version->filename()]]);
            $this->store($doc, $req, 'attachment', $data['to'], $meta, $data['subject'], $data['body'], $html, $by);

            $doc->update(['status' => 'sent', 'signer_email' => $data['to']]);
            $doc->lead?->log('system', "Emailed “{$doc->title}” to {$data['to']} to sign and return.", ['document_id' => $doc->id]);

            return $req;
        });
    }

    /** After online signing: the signed PDF to the signer. Never throws. */
    public function sendSigned(DocumentSignature $sig, string $pdf): void
    {
        try {
            $doc = $sig->document;
            $to = $sig->signer_email ?: $doc->signer_email;
            if (!$to) {
                return;
            }
            $req = $sig->request;
            $account = $req?->account()->where('is_active', true)->first() ?? MailAccount::default();
            $d = $this->draft($doc, 'signed_copy', $req?->sender);
            $html = $this->render($doc, 'signed_copy', $d['subject'], $d['body']);
            $meta = $this->deliver($account, $to, $d['subject'], $html, [[$pdf, Str::slug($doc->title) . '-signed.pdf']]);
            $this->store($doc, $req, 'signed_copy', $to, $meta, $d['subject'], $d['body'], $html, null);
        } catch (\Throwable $e) {
            Log::warning("Signed copy email failed for document #{$sig->document_id}: {$e->getMessage()}");
        }
    }

    /**
     * Send one email; returns [fromAddress, fromName, cc]. $attachments: [[bytes, filename], …].
     * $mask: values hidden in the Sent-folder copy. $signerOnly: no "CC every outgoing email" copy.
     */
    private function deliver(?MailAccount $account, string $to, string $subject, string $html, array $attachments = [], ?array $mask = null, bool $signerOnly = false): array
    {
        $fromAddress = $account?->from_address ?: config('mail.from.address');
        $fromName = $account?->from_name ?: config('mail.from.name');
        $cc = $signerOnly ? [] : MailCc::current($to);
        $mailer = $account ? $account->mailer() : Mail::mailer();

        if ($mask) {
            SentFolderCopy::maskNext($mask);
        }
        $send = fn () => $mailer->html($html, function ($m) use ($to, $subject, $fromAddress, $fromName, $cc, $account, $attachments) {
            $m->to($to)->from($fromAddress, $fromName)->subject($subject);
            if ($cc) {
                $m->cc($cc);
            }
            if ($account?->reply_to) {
                $m->replyTo($account->reply_to, $fromName);
            }
            foreach ($attachments as [$bytes, $name]) {
                $m->attachData($bytes, $name, ['mime' => 'application/pdf']);
            }
        });
        try {
            // Without sendingOwn() the system list is added to every message as it leaves (MailCc::apply).
            $signerOnly ? MailCc::sendingOwn($send) : $send();
        } finally {
            SentFolderCopy::clearMask();
        }
        return [$fromAddress, $fromName, $cc];
    }

    private function store(Document $doc, ?DocumentRequest $req, string $kind, string $to, array $meta, string $subject, string $body, string $html, ?User $by): DocumentEmail
    {
        [$fromAddress, $fromName, $cc] = $meta;
        return DocumentEmail::create([
            'document_id' => $doc->id, 'request_id' => $req?->id, 'kind' => $kind,
            'from_address' => $fromAddress, 'from_name' => $fromName, 'to_address' => $to,
            'cc' => $cc ? implode(', ', $cc) : null, 'subject' => $subject, 'body' => $body, 'html' => $html, 'user_id' => $by?->id,
        ]);
    }
}
