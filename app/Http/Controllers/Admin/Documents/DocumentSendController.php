<?php

namespace App\Http\Controllers\Admin\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentEmail;
use App\Models\DocumentRequest;
use App\Models\MailAccount;
use App\Services\Documents\DocumentMailer;
use App\Support\Contact;
use Illuminate\Http\Request;

/**
 * Sending a document: the composer (signing link or PDF attachment), preview, send, cancel a request,
 * the super-admin-only code, and stored email copies.
 */
class DocumentSendController extends Controller
{
    public function __construct(private DocumentMailer $mailer) {}

    /** The composer modal body (also included on the document page). */
    public function composer(Request $request, Document $document)
    {
        $method = $request->input('method') === 'attachment' ? 'attachment' : 'link';
        return view('admin.documents._composer', $this->composerData($request, $document, $method));
    }

    public static function composerData(Request $request, Document $document, string $method): array
    {
        $mailer = app(DocumentMailer::class);
        $draft = $mailer->draft($document, $method === 'link' ? 'sign_link' : 'attachment', $request->user());
        return [
            'document' => $document,
            'method'   => $method,
            'draft'    => $draft,
            'accounts' => MailAccount::choicesFor($request->user()),
            'account'  => MailAccount::resolveFor($request->user()),
            // The signing link and code are never copied (DocumentMailer::sendLink).
            'cc'       => $method === 'link' ? [] : \App\Support\MailCc::current($document->signer_email),
        ];
    }

    /** Live preview HTML (never contains a code or a working link). */
    public function preview(Request $request, Document $document)
    {
        $data = $request->validate([
            'kind'    => 'required|in:sign_link,sign_code,attachment',
            'subject' => 'nullable|string|max:255',
            'body'    => 'nullable|string|max:10000',
        ]);
        $draft = $this->mailer->draft($document, $data['kind'], $request->user());
        $subject = $data['kind'] === 'sign_code' ? $draft['subject'] : ($data['subject'] ?? $draft['subject']);
        $body = $data['kind'] === 'sign_code' ? $draft['body'] : ($data['body'] ?? $draft['body']);

        return response()->json(['html' => $this->mailer->render($document, $data['kind'], $subject, $body)]);
    }

    public function send(Request $request, Document $document)
    {
        if (!Contact::visible() && trim((string) $request->input('to')) === '') {
            $request->merge(['to' => $document->signer_email]);
        }
        $data = $request->validate([
            'method'          => 'required|in:link,attachment',
            'to'              => 'required|email|max:255',
            'subject'         => 'required|string|max:255',
            'body'            => 'required|string|max:10000',
            'mail_account_id' => 'nullable|integer',
        ], ['to.required' => 'Enter the signer\'s email address.']);

        if ($document->isLocked()) {
            return back()->with('error', 'This document is already signed.');
        }
        if ($document->status === 'cancelled') {
            return back()->with('error', 'This document is cancelled. Reopen it before sending.');
        }
        if ($document->isCompleted()) {
            return back()->with('error', 'This document is marked completed. Reopen it before sending it for signing.');
        }
        if (!$document->currentVersion) {
            return back()->with('error', 'Upload the PDF first.');
        }

        $account = MailAccount::resolveFor($request->user(), $request->integer('mail_account_id') ?: null);
        try {
            if ($data['method'] === 'link') {
                $this->mailer->sendLink($document, $request->user(), $account, $data);
                $msg = 'Signing link sent to ' . Contact::email($data['to']) . '. The 6-digit code went in a separate email.';
            } else {
                $this->mailer->sendAttachment($document, $request->user(), $account, $data);
                $msg = 'PDF emailed to ' . Contact::email($data['to']) . '. Record the signed copy when it comes back.';
            }
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->with('error', 'The email could not be sent: ' . $e->getMessage());
        }

        return back()->with('success', $msg);
    }

    public function cancel(Document $document, DocumentRequest $signRequest)
    {
        abort_unless((int) $signRequest->document_id === (int) $document->id, 404);
        if ($signRequest->status !== 'active') {
            return back()->with('error', 'This request is no longer active.');
        }
        $signRequest->update(['status' => 'cancelled']);
        if ($document->status === 'sent' && !$document->requests()->getQuery()->where('status', 'active')->exists()) {
            $document->update(['status' => 'draft']);
        }
        return back()->with('success', $signRequest->method === 'link' ? 'Signing link cancelled. It no longer works.' : 'Request cancelled.');
    }

    /** Super admin only (Permissions::SUPER_ADMIN_ONLY). */
    public function code(Document $document, DocumentRequest $signRequest)
    {
        abort_unless((int) $signRequest->document_id === (int) $document->id && $signRequest->method === 'link', 404);
        return response()->json(['code' => $signRequest->code], 200, ['Cache-Control' => 'no-store']);
    }

    public function email(Document $document, DocumentEmail $email)
    {
        abort_unless((int) $email->document_id === (int) $document->id, 404);
        return view('admin.documents.email', compact('document', 'email'));
    }
}
