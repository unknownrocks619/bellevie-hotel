<?php

namespace App\Http\Controllers\Admin\Sheet;

use Illuminate\Contracts\Support\MessageProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\MessageBag;

/**
 * What ReturnsToSheet::backToSheet() hands back when the guest panel (or a dialog opened over it) posted the form from the page without
 * leaving it: the same ->with() / ->withErrors() / ->withInput() chain a redirect takes, answered as JSON instead, so a controller does not
 * have to know which of the two it is talking to.
 *
 *   { ok, message, errors: {field: [..]}, stay, focus, flash: {key: value} }
 *
 * ->with('success'|'error', text) is the message (an error also makes it a 422), ->withErrors() fills "errors" (422), anything else
 * ->with() carries (e.g. open_invoice_email: the id of the invoice whose email dialog is to open next) goes under "flash".
 * "stay" is the guest the panel should show now (null: the stay is gone, so the panel closes).
 */
class SheetReply extends JsonResponse
{
    private array $body;

    public function __construct(?int $stay, ?string $focus)
    {
        $this->body = ['ok' => true, 'message' => null, 'errors' => new \stdClass, 'stay' => $stay, 'focus' => $focus, 'flash' => new \stdClass];
        parent::__construct($this->body);
    }

    public function with($key, $value = null): static
    {
        foreach (is_array($key) ? $key : [$key => $value] as $k => $v) {
            if ($k === 'success') {
                $this->body['message'] = $v;
            } elseif ($k === 'error') {
                $this->body['message'] = $v;
                $this->fail();
            } else {
                $flash = (array) $this->body['flash'];
                $flash[$k] = $v;
                $this->body['flash'] = $flash;
            }
        }

        return $this->sync();
    }

    public function withErrors($provider, $key = 'default'): static
    {
        $bag = $provider instanceof MessageProvider ? $provider->getMessageBag() : new MessageBag((array) $provider);
        $this->body['errors'] = $bag->messages() ?: new \stdClass;
        $this->body['message'] ??= $bag->first() ?: null;
        $this->fail();

        return $this->sync();
    }

    /** A redirect keeps what was typed for the next page; here the form is still on screen with it. */
    public function withInput(): static
    {
        return $this;
    }

    private function fail(): void
    {
        $this->body['ok'] = false;
        $this->setStatusCode(422);
    }

    private function sync(): static
    {
        $this->setData($this->body);

        return $this;
    }
}
