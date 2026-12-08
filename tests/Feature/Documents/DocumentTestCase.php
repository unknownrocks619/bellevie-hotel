<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Shared helpers for the Documents tests. */
abstract class DocumentTestCase extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('dc') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    protected function document(array $attrs = []): Document
    {
        return Document::create($attrs + [
            'title' => 'Hall hire contract', 'description' => 'Main hall, March', 'category' => 'Conference contract',
            'status' => 'draft', 'signer_email' => 'client@example.test', 'signer_name' => 'Asha Rai', 'signer_company' => 'Acme NGO',
        ]);
    }

    /** A current version with one box per page. */
    protected function version(Document $doc, array $attrs = []): DocumentVersion
    {
        $v = $doc->versions()->create($attrs + [
            'version' => ($doc->versions()->max('version') ?? 0) + 1,
            'original_filename' => 'contract.pdf', 'public_id' => 'test/documents/v' . uniqid(), 'bytes' => 1000,
            'sha256' => hash('sha256', 'pdf'), 'page_sizes' => [[595.28, 841.89]],
            'fields' => [['id' => 'f1', 'page' => 1, 'x' => 0.1, 'y' => 0.7, 'w' => 0.35, 'h' => 0.12]],
        ]);
        $doc->update(['current_version_id' => $v->id]);
        return $v;
    }

    protected function linkRequest(Document $doc, string $token, string $code, array $attrs = []): DocumentRequest
    {
        return $doc->requests()->create($attrs + [
            'version_id' => $doc->current_version_id, 'method' => 'link', 'to_email' => 'client@example.test',
            'token_hash' => hash('sha256', $token), 'code' => $code, 'expires_at' => now()->addDays(14), 'status' => 'active',
        ]);
    }
}
