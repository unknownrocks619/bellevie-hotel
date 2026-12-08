<?php

namespace App\Services\Documents;

use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\DocumentSignature;
use App\Services\HistoryRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The public signing flow: which state a link is in, checking the 6-digit code (5 wrong tries lock the link),
 * and signing (stamped PDF stored privately, request + document marked signed, History and lead timeline).
 * Verification lives in the signer's session: "doc_sign.{request id}" = the version id they were shown.
 */
class DocumentSigning
{
    public const MESSAGES = [
        'invalid'   => 'This link is no longer valid. Please ask the hotel to send it again.',
        'expired'   => 'This link has expired. Please ask the hotel to send you a new one.',
        'replaced'  => 'A newer link was sent for this document. Please use the link in the most recent email from the hotel.',
        'changed'   => 'This document was changed. Please ask the hotel for a new link.',
        'locked'    => 'This link was locked after too many wrong codes. Please ask the hotel to send it again.',
        'cancelled' => 'The hotel has withdrawn this document. Please contact them if you have questions.',
        'verify'    => 'Please enter your 6-digit code again.',
    ];

    public function __construct(private DocumentFiles $files, private DocumentStamper $stamper, private DocumentMailer $mailer, private HistoryRecorder $history) {}

    /** [request|null, state]: ok | signed | invalid | expired | replaced | changed | locked | cancelled. */
    public function resolve(string $token): array
    {
        $r = DocumentRequest::findByToken($token);
        if (!$r || $r->method !== 'link' || !$r->document) {
            return [null, 'invalid'];
        }
        return [$r, $this->stateOf($r, $r->document)];
    }

    public function message(string $state): string
    {
        return self::MESSAGES[$state] ?? self::MESSAGES['invalid'];
    }

    public function markViewed(DocumentRequest $r, Request $req): void
    {
        if ($r->viewed_at) {
            return;
        }
        $r->forceFill(['viewed_at' => now()])->save();
        $this->log($r, 'opened', 'Opened the signing link', $req);
    }

    public function isVerified(DocumentRequest $r, Request $req): bool
    {
        return (int) $req->session()->get("doc_sign.{$r->id}") === (int) $r->version_id && $r->version_id !== null;
    }

    /** True when the code is right. A wrong code counts; the 5th locks the request. */
    public function verify(DocumentRequest $r, string $code, Request $req): bool
    {
        return DB::transaction(function () use ($r, $code, $req) {
            $r = DocumentRequest::whereKey($r->id)->lockForUpdate()->first();
            if (!$r->isUsable()) {
                return false;
            }
            if (hash_equals((string) $r->code, $code)) {
                $r->forceFill(['verified_at' => $r->verified_at ?? now()])->save();
                $req->session()->put("doc_sign.{$r->id}", $r->version_id);
                $req->session()->regenerate();
                $this->log($r, 'verified', 'Entered the correct code', $req);
                return true;
            }
            $r->attempts++;
            if ($r->attempts >= DocumentRequest::MAX_ATTEMPTS) {
                $r->status = 'locked';
            }
            $r->save();
            $this->log($r, 'code_failed', $r->status === 'locked'
                ? 'Entered a wrong code ' . DocumentRequest::MAX_ATTEMPTS . ' times; the link is locked'
                : "Entered a wrong code ({$r->attempts} of " . DocumentRequest::MAX_ATTEMPTS . ')', $req);
            return false;
        });
    }

    /**
     * Sign: stamp the exact version the signer was shown, store it, mark everything signed.
     * $input: name, company, title, date (Y-m-d), png (binary). Throws SigningRefused, or anything from
     * stamping / storage (then nothing is changed).
     */
    public function sign(DocumentRequest $r, array $input, Request $req): DocumentSignature
    {
        [$sig, $pdf] = DB::transaction(function () use ($r, $input, $req) {
            $r = DocumentRequest::whereKey($r->id)->lockForUpdate()->first();
            $doc = Document::whereKey($r->document_id)->lockForUpdate()->first();
            $state = $this->stateOf($r, $doc);
            if ($state !== 'ok') {
                throw new SigningRefused($state, $state === 'signed' ? 'This document has already been signed.' : $this->message($state));
            }
            $seen = (int) $req->session()->get("doc_sign.{$r->id}");
            if (!$seen) {
                throw new SigningRefused('verify', $this->message('verify'));
            }
            if ($seen !== (int) $r->version_id || (int) $doc->current_version_id !== (int) $r->version_id) {
                throw new SigningRefused('changed', $this->message('changed'));
            }

            $version = $r->version;
            $source = $this->files->fetch($version->public_id);
            if (!hash_equals($version->sha256, hash('sha256', $source))) {
                throw new \RuntimeException("Stored file of document #{$doc->id} v{$version->version} does not match its fingerprint.");
            }

            $now = now();
            $facts = [
                'name' => $input['name'], 'company' => $input['company'], 'title' => $input['title'], 'date' => $input['date'],
                'png' => $input['png'], 'email' => $r->to_email, 'ip' => $req->ip(), 'user_agent' => (string) $req->userAgent(),
                'code_verified_at' => $r->verified_at, 'signed_at' => $now, 'sent_by' => $r->sender?->name,
                'request_id' => $r->id, 'document_title' => $doc->title, 'version' => $version->version, 'source_sha256' => $version->sha256,
            ];
            // The signed copy (signer, staff) and the signing record (super admins only) are separate private files.
            $pdf = $this->stamper->stamp($version, $source, $facts);
            $record = $this->stamper->record($facts + ['signed_sha256' => hash('sha256', $pdf)]);
            $stored = $this->files->push($pdf, 'signed.pdf', 'signed');
            $storedRecord = $this->files->push($record, 'signing-record.pdf', 'records');

            $sig = DocumentSignature::create([
                'document_id' => $doc->id, 'version_id' => $version->id, 'request_id' => $r->id, 'method' => 'online',
                'signer_name' => $input['name'], 'signer_company' => $input['company'], 'signer_title' => $input['title'],
                'signed_date' => $input['date'], 'signer_email' => $r->to_email,
                'signature_png' => base64_encode($input['png']), 'ip' => $req->ip(),
                'user_agent' => mb_substr((string) $req->userAgent(), 0, 255), 'code_verified_at' => $r->verified_at, 'signed_at' => $now,
                'signed_public_id' => $stored['public_id'], 'signed_resource_type' => $stored['resource_type'], 'signed_format' => 'pdf',
                'signed_sha256' => hash('sha256', $pdf), 'signed_bytes' => strlen($pdf), 'source_sha256' => $version->sha256,
                'record_public_id' => $storedRecord['public_id'], 'record_sha256' => hash('sha256', $record),
            ]);
            $r->forceFill(['status' => 'signed'])->save();
            $doc->closeActiveRequests('replaced', $r->id);
            $doc->forceFill([
                'status' => 'signed', 'signed_at' => $now,
                'signer_name' => $input['name'], 'signer_company' => $input['company'], 'signer_title' => $input['title'],
            ])->save();

            $this->log($r, 'signed', "Signed by {$input['name']} ({$input['title']}, {$input['company']})", $req, $doc);
            $doc->lead?->log('system', "“{$doc->title}” was signed online by {$input['name']} ({$input['company']}).", ['document_id' => $doc->id]);

            return [$sig, $pdf];
        });

        $req->session()->put("doc_signed.{$r->id}", true);
        $this->mailer->sendSigned($sig, $pdf);

        return $sig;
    }

    private function stateOf(DocumentRequest $r, Document $doc): string
    {
        return match (true) {
            $doc->trashed() => 'invalid',
            $r->status === 'signed' || $doc->isLocked() => 'signed',
            $r->status === 'replaced' => (int) $doc->current_version_id !== (int) $r->version_id ? 'changed' : 'replaced',
            $r->status === 'locked' => 'locked',
            $r->status === 'cancelled', $doc->status === 'cancelled' => 'cancelled',
            $r->status === 'expired', $r->isExpired() => 'expired',
            $r->status !== 'active' => 'invalid',
            default => 'ok',
        };
    }

    private function log(DocumentRequest $r, string $event, string $description, Request $req, ?Document $doc = null): void
    {
        $this->history->log('documents', 'edit', $event, $description, $req, $doc ?? $r->document, 'Signer · ' . $r->to_email);
    }
}
