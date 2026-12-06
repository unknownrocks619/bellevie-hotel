<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvAttachment;
use App\Models\InvDocument;
use App\Services\Inventory\ReceiptStore;
use Illuminate\Http\Request;

/**
 * Supplier bills / receipts on goods received, direct purchases and returns (route names
 * admin.inventory.purchases.attachments.*, so the "Purchase orders & suppliers" permissions apply:
 * view to open, receive to add, delete to remove). Files are private: opening one redirects to a
 * signed Cloudinary link that expires after a few minutes.
 */
class AttachmentController extends InventoryController
{
    public const TYPES = ['purchase', 'purchase_return'];

    public function show(Request $request, InvDocument $document, InvAttachment $attachment, ReceiptStore $store)
    {
        $this->assertBelongs($document, $attachment);
        return redirect()->away($store->signedUrl($attachment, $request->boolean('download')));
    }

    public function store(Request $request, InvDocument $document, ReceiptStore $store)
    {
        abort_unless(in_array($document->type, self::TYPES, true), 404);
        $request->validate(['receipts' => 'required|array|min:1'] + ReceiptStore::rules(), ReceiptStore::messages() + ['receipts.required' => 'Choose at least one file.']);
        [$done, $error] = $store->attach($document, $request->file('receipts', []), $this->user());

        $back = redirect()->route('admin.inventory.entries.show', $document);
        if ($error) {
            return $back->with('error', $error);
        }
        return $back->with('success', $done === 1 ? 'Receipt attached.' : "{$done} receipts attached.");
    }

    public function destroy(InvDocument $document, InvAttachment $attachment, ReceiptStore $store)
    {
        $this->assertBelongs($document, $attachment);
        try {
            $store->delete($attachment);
        } catch (\Throwable $e) {
            return back()->with('error', "{$attachment->original_name} couldn't be removed: {$e->getMessage()}");
        }
        return redirect()->route('admin.inventory.entries.show', $document)->with('success', "{$attachment->original_name} removed.");
    }

    private function assertBelongs(InvDocument $document, InvAttachment $attachment): void
    {
        abort_unless($attachment->document_id === $document->id && in_array($document->type, self::TYPES, true), 404);
    }
}
