<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Services\Documents\DocumentFiles;
use App\Services\Documents\DocumentSigning;
use App\Services\Documents\SigningRefused;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Public page where the signer opens the emailed link: enter the 6-digit code, review the PDF, sign.
 * Routes: documents.sign.show | verify | file | store | download (see routes/web.php).
 */
class DocumentSignController extends Controller
{
    public const MAX_PNG_BYTES = 512000;

    public function __construct(private DocumentSigning $signing, private DocumentFiles $files) {}

    public function show(Request $request, string $token)
    {
        [$r, $state] = $this->signing->resolve($token);

        if ($r && $request->session()->get("doc_signed.{$r->id}")) {
            return $this->page('done', $r);
        }
        if ($state === 'signed') {
            return $this->page('invalid', $r, 'This document has already been signed' . ($r->document->signed_at ? ' on ' . $r->document->signed_at->format('d F Y') : '') . '. Thank you.');
        }
        if ($state === 'locked') {
            return $this->page('invalid', $r, 'This link was locked after too many wrong codes. Please ask the hotel to send it again.');
        }
        if ($state !== 'ok') {
            return $this->page('invalid', $r, $this->signing->message($state));
        }

        $this->signing->markViewed($r, $request);
        if (!$this->signing->isVerified($r, $request)) {
            return $this->page('code', $r);
        }
        return $this->page('sign', $r);
    }

    public function verify(Request $request, string $token)
    {
        [$r, $state] = $this->signing->resolve($token);
        if ($state !== 'ok') {
            return redirect()->route('documents.sign.show', $token);
        }
        $code = preg_replace('/\D+/', '', (string) $request->input('code'));
        if (strlen($code) !== 6) {
            return back()->with('error', 'Enter the 6 digits of your code.');
        }
        if ($this->signing->verify($r, $code, $request)) {
            return redirect()->route('documents.sign.show', $token);
        }
        $r->refresh();
        if ($r->status === 'locked') {
            return redirect()->route('documents.sign.show', $token);
        }
        $left = DocumentRequest::MAX_ATTEMPTS - $r->attempts;
        return back()->with('error', "That code is not right. You have {$left} " . Str::plural('try', $left) . ' left.');
    }

    /** The PDF for pdf.js, only after the code was entered. */
    public function file(Request $request, string $token)
    {
        [$r, $state] = $this->signing->resolve($token);
        abort_unless($state === 'ok' && $this->signing->isVerified($r, $request), 403);

        return response($this->files->fetch($r->version->public_id), 200, [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function store(Request $request, string $token)
    {
        [$r, $state] = $this->signing->resolve($token);
        if (!$r) {
            return redirect()->route('documents.sign.show', $token);
        }
        $data = $request->validate([
            'name'      => 'required|string|max:120',
            'company'   => 'required|string|max:120',
            'title'     => 'required|string|max:120',
            'date'      => 'required|date|after:2000-01-01|before_or_equal:' . today()->addDay()->toDateString(),
            'signature' => 'required|string|starts_with:data:image/png;base64,',
            'agree'     => 'accepted',
        ], [
            'name.required' => 'Enter your full name.', 'company.required' => 'Enter your company name.',
            'title.required' => 'Enter your title or position.', 'date.required' => 'Enter the date.',
            'signature.required' => 'Add your signature.', 'signature.starts_with' => 'Add your signature again.',
            'agree.accepted' => 'Please confirm that this is your signature.',
        ]);
        $png = base64_decode(substr($data['signature'], strlen('data:image/png;base64,')), true);
        if ($png === false || strlen($png) > self::MAX_PNG_BYTES || !str_starts_with($png, "\x89PNG") || !@imagecreatefromstring($png)) {
            throw ValidationException::withMessages(['signature' => 'Add your signature again.']);
        }

        try {
            $this->signing->sign($r, [
                'name' => trim($data['name']), 'company' => trim($data['company']), 'title' => trim($data['title']),
                'date' => \Carbon\Carbon::parse($data['date'])->toDateString(), 'png' => $png,
            ], $request);
        } catch (SigningRefused $e) {
            return redirect()->route('documents.sign.show', $token)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput($request->except('signature'))->with('error', "We couldn't save your signature, please try again in a minute.");
        }

        return redirect()->route('documents.sign.show', $token);
    }

    /** The signed copy, for the browser that just signed it. */
    public function download(Request $request, string $token)
    {
        $r = DocumentRequest::findByToken($token);
        abort_unless($r && $request->session()->get("doc_signed.{$r->id}"), 403);
        $sig = $r->document->signature;
        abort_unless($sig && $sig->signed_public_id && (int) $sig->request_id === (int) $r->id, 404);

        return response($this->files->fetch($sig->signed_public_id, $sig->signed_resource_type, $sig->signed_format), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . (Str::slug($r->document->title) ?: 'document') . '-signed.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function page(string $step, ?DocumentRequest $r, ?string $message = null)
    {
        $view = match ($step) {
            'invalid' => 'frontend.documents.invalid',
            'done' => 'frontend.documents.done',
            default => 'frontend.documents.sign',
        };
        return response()->view($view, [
            'step' => $step, 'req' => $r, 'doc' => $r?->document, 'message' => $message,
            'brand' => \App\Support\MailBrand::data(),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
