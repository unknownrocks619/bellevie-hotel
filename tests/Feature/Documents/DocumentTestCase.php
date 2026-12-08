<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Documents\DocumentFiles;
use App\Services\Documents\PdfInspector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Shared helpers for the Documents tests. */
abstract class DocumentTestCase extends TestCase
{
    use DatabaseTransactions;

    /** public_id => bytes of everything the fake storage holds. */
    public array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $test = $this;
        // No Cloudinary in tests: keep files in memory.
        $this->app->instance(DocumentFiles::class, new class($test) extends DocumentFiles {
            public function __construct(private $test) {}
            public function push(string $bytes, string $filename, string $kind): array
            {
                $id = "test/documents/{$kind}/" . uniqid();
                $this->test->files[$id] = $bytes;
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'pdf';
                return ['public_id' => $id, 'bytes' => strlen($bytes), 'resource_type' => 'image', 'format' => $ext];
            }
            public function fetch(string $publicId, string $resourceType = 'image', string $format = 'pdf'): string
            {
                return $this->test->files[$publicId] ?? throw new \RuntimeException("missing {$publicId}");
            }
            public function signedUrl(string $publicId, string $resourceType = 'image', string $format = 'pdf', bool $download = false): string
            {
                return 'https://api.cloudinary.test/download/' . $publicId;
            }
            public function remove(string $publicId, string $resourceType = 'image'): void
            {
                unset($this->test->files[$publicId]);
            }
        });
    }

    /** A real PDF file stored in the fake storage, as a current version. */
    protected function storedVersion(Document $doc, array $pages = ['P'], ?array $fields = null): DocumentVersion
    {
        $bytes = PdfInspectorTest::pdf($pages);
        $id = 'test/documents/versions/' . uniqid();
        $this->files[$id] = $bytes;
        return $this->version($doc, [
            'public_id' => $id, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'page_sizes' => (new PdfInspector())->pageSizes($bytes),
            'fields' => $fields ?? [['id' => 'f1', 'page' => 1, 'x' => 0.1, 'y' => 0.7, 'w' => 0.35, 'h' => 0.12]],
        ]);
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
