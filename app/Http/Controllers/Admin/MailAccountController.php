<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** SMTP accounts, managed from Settings → Email / SMTP. */
class MailAccountController extends Controller
{
    public function store(Request $request)
    {
        $account = MailAccount::create($this->validated($request));
        if ($account->is_default || MailAccount::count() === 1) {
            $account->makeDefault();
        }

        return redirect()->to(route('admin.settings.index') . '#email')->with('success', "Mail account \"{$account->name}\" added.");
    }

    public function update(Request $request, MailAccount $mailAccount)
    {
        $data = $this->validated($request, $mailAccount);
        $mailAccount->update($data);
        if ($mailAccount->is_default) {
            $mailAccount->makeDefault();
        }

        return redirect()->to(route('admin.settings.index') . '#email')->with('success', "Mail account \"{$mailAccount->name}\" saved.");
    }

    public function destroy(MailAccount $mailAccount)
    {
        $users = $mailAccount->users()->count();
        $wasDefault = $mailAccount->is_default;
        $mailAccount->delete(); // staff using it fall back to the default account
        if ($wasDefault && ($next = MailAccount::active()->orderBy('id')->first())) {
            $next->makeDefault();
        }

        return redirect()->to(route('admin.settings.index') . '#email')->with('success', "Mail account removed." . ($users ? " {$users} staff " . ($users === 1 ? 'member now sends' : 'members now send') . ' from the default account.' : ''));
    }

    /** Send a short test message through the account to check the SMTP details. */
    public function test(Request $request, MailAccount $mailAccount)
    {
        $to = $request->validate(['to' => 'required|email|max:255'], [], ['to' => 'recipient'])['to'];
        session(['mail_test_to' => $to]); // offered again next time

        \App\Services\SentFolderCopy::$inline = true; // report the Sent copy result on this page
        try {
            $mailAccount->mailer(real: true)->raw( // the real server, even in local development
                "This is a test email from {$mailAccount->name} ({$mailAccount->host}). If you can read this, the account works.",
                function ($m) use ($mailAccount, $to) {
                    $m->to($to)->from($mailAccount->from_address, $mailAccount->from_name ?: null)->subject('Test email — ' . $mailAccount->name);
                }
            );
        } catch (\Throwable $e) {
            return redirect()->to(route('admin.settings.index') . '#email')->with('error', "Test email failed: " . $e->getMessage());
        }

        $message = "Test email sent to {$to} from \"{$mailAccount->name}\".";
        if ($mailAccount->save_to_sent) {
            $mailAccount->refresh();
            if ($mailAccount->sent_copy_error) {
                return redirect()->to(route('admin.settings.index') . '#email')->with('error', $message . ' But the copy could not be saved in the Sent folder: ' . $mailAccount->sent_copy_error);
            }
            $message .= " A copy was saved in the \"{$mailAccount->sent_folder}\" folder.";
        }

        return redirect()->to(route('admin.settings.index') . '#email')->with('success', $message);
    }

    private function validated(Request $request, ?MailAccount $account = null): array
    {
        $data = $request->validate([
            'name'         => 'required|string|max:100',
            'host'         => 'required|string|max:255',
            'port'         => 'required|integer|min:1|max:65535',
            'encryption'   => ['nullable', Rule::in(['tls', 'ssl'])],
            'username'     => 'nullable|string|max:255',
            'password'     => 'nullable|string|max:255',
            'from_address' => 'required|email|max:255',
            'from_name'    => 'nullable|string|max:255',
            'reply_to'     => 'nullable|email|max:255',
            'imap_host'       => 'nullable|string|max:255',
            'imap_port'       => 'nullable|integer|min:1|max:65535',
            'imap_encryption' => ['nullable', Rule::in(['ssl', 'tls'])],
            'sent_folder'     => 'nullable|string|max:255',
        ], [], ['from_address' => 'from address', 'imap_host' => 'IMAP host', 'imap_port' => 'IMAP port']);

        $data['is_default'] = $request->boolean('is_default');
        $data['is_active'] = $request->boolean('is_active');
        $data['encryption'] = $data['encryption'] ?? null;
        $data['save_to_sent'] = $request->boolean('save_to_sent');
        $data['imap_port'] = $data['imap_port'] ?? 993;
        $data['imap_encryption'] = $data['imap_encryption'] ?? null;

        // Blank password on edit = keep the saved one.
        if ($account && ($data['password'] ?? '') === '') {
            unset($data['password']);
        }

        return $data;
    }
}
