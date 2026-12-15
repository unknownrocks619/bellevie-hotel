<?php

namespace Tests\Feature\Sheet;

use App\Services\Sheet\GoogleSheetFetcher;
use App\Services\Sheet\SyncException;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The real fetcher with Google faked: signing in as the service account and downloading the export. */
class GoogleSheetFetcherTest extends TestCase
{
    private ?string $keyFile = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->keyFile = tempnam(sys_get_temp_dir(), 'gk');
        file_put_contents($this->keyFile, json_encode(['type' => 'service_account', 'client_email' => 'sync@proj.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['sheet.google_credentials' => $this->keyFile]);
    }

    protected function tearDown(): void
    {
        $this->keyFile && @unlink($this->keyFile);
        parent::tearDown();
    }

    public function test_it_signs_in_with_a_signed_jwt_and_downloads_the_sheet_as_xlsx(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
            'www.googleapis.com/drive/v3/files/*' => \Illuminate\Support\Facades\Http::response("PK\x03\x04fake-xlsx", 200),
        ]);
        $f = new GoogleSheetFetcher();
        $this->assertTrue($f->configured());
        $this->assertSame('sync@proj.iam.gserviceaccount.com', $f->serviceEmail());

        $path = $f->fetch('1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg');
        $this->assertFileExists($path);
        $this->assertStringStartsWith('PK', (string) file_get_contents($path));
        @unlink($path);

        \Illuminate\Support\Facades\Http::assertSent(function ($r) {
            if (str_contains($r->url(), 'oauth2.googleapis.com')) {
                $d = $r->data();
                $parts = explode('.', $d['assertion'] ?? '');

                return $d['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer' && count($parts) === 3
                    && json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true)['scope'] === 'https://www.googleapis.com/auth/drive.readonly';
            }

            return str_contains($r->url(), '/export?mimeType=') && $r->hasHeader('Authorization', 'Bearer tok-123');
        });
    }

    public function test_a_sheet_that_is_not_shared_gives_a_message_naming_the_account_to_share_with(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'tok']),
            'www.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'File not found: x.']], 404),
        ]);
        try {
            (new GoogleSheetFetcher())->fetch('1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg');
            $this->fail('expected a SyncException');
        } catch (SyncException $e) {
            $this->assertStringContainsString('sync@proj.iam.gserviceaccount.com', $e->getMessage());
            $this->assertStringNotContainsString('BEGIN', $e->getMessage());
        }
    }

    public function test_without_a_key_file_nothing_is_attempted(): void
    {
        config(['sheet.google_credentials' => '/no/such/file.json']);
        $f = new GoogleSheetFetcher();
        $this->assertFalse($f->configured());
        $this->assertNull($f->serviceEmail());
        $this->expectException(SyncException::class);
        $f->fetch('1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg');
    }

    public function test_the_key_problem_is_described_in_plain_words(): void
    {
        $f = new GoogleSheetFetcher();
        $this->assertNull($f->keyProblem());

        config(['sheet.google_credentials' => '']);
        $this->assertStringContainsString('not set in .env', $f->keyProblem());
        config(['sheet.google_credentials' => '/no/such/key.json']);
        $this->assertStringContainsString('was not found', $f->keyProblem());
        $bad = tempnam(sys_get_temp_dir(), 'gk');
        file_put_contents($bad, '{"hello":"world"}');
        config(['sheet.google_credentials' => $bad]);
        $this->assertStringContainsString('not a Google service account key', $f->keyProblem());
        @unlink($bad);
    }

    public function test_the_connection_test_reports_a_missing_key_without_touching_google(): void
    {
        \Illuminate\Support\Facades\Http::fake();
        config(['sheet.google_credentials' => '/no/such/key.json']);
        $r = app(\App\Services\Sheet\SyncConnectionTest::class)->run('https://docs.google.com/spreadsheets/d/1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg/edit');
        $this->assertFalse($r['ok']);
        $this->assertCount(1, $r['steps']);
        $this->assertSame('Service account key', $r['steps'][0]['label']);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_a_slow_download_is_retried_once_and_a_timeout_is_explained(): void
    {
        $f = new GoogleSheetFetcher();
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 't', 'expires_in' => 3600]),
            'www.googleapis.com/*' => \Illuminate\Support\Facades\Http::sequence()
                ->pushFailedConnection('cURL error 28: Operation timed out')
                ->push("PK\x03\x04fake", 200),
        ]);
        $path = $f->fetch('abc123');
        $this->assertFileExists($path);
        @unlink($path);
    }

    public function test_a_download_that_keeps_timing_out_says_what_happened(): void
    {
        $f = new GoogleSheetFetcher();
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 't2', 'expires_in' => 3600]),
            'www.googleapis.com/*' => \Illuminate\Support\Facades\Http::failedConnection('cURL error 28: Operation timed out'),
        ]);
        try {
            $f->fetch('abc123');
            $this->fail('should have thrown');
        } catch (\App\Services\Sheet\SyncException $e) {
            $this->assertStringContainsString('did not answer in time', $e->getMessage());
            $this->assertStringContainsString('next scheduled sync will try again', $e->getMessage());
        }
    }

    public function test_the_last_editor_is_read_by_name_only_and_a_failure_gives_null(): void
    {
        $f = new GoogleSheetFetcher();
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 't', 'expires_in' => 3600]),
            'www.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['modifiedTime' => '2026-12-15T13:41:55.571Z', 'lastModifyingUser' => ['displayName' => 'Rita Sharma']]),
        ]);
        $this->assertSame(['name' => 'Rita Sharma', 'at' => '2026-12-15T13:41:55.571Z'], $f->lastEditor('abc'));
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r->url(), 'drive/v3/files/abc') && str_contains($r->url(), 'displayName') && !str_contains($r->url(), 'emailAddress'));
    }

    public function test_the_last_editor_is_null_when_google_refuses(): void
    {
        $f = new GoogleSheetFetcher();
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 't', 'expires_in' => 3600]),
            'www.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'nope']], 403),
        ]);
        $this->assertNull($f->lastEditor('abc'));
    }

    public function test_a_limited_download_gives_up_after_one_try_and_is_marked_transient(): void
    {
        $f = new GoogleSheetFetcher();
        \Illuminate\Support\Facades\Http::fake([
            'oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::response(['access_token' => 't3', 'expires_in' => 3600]),
            'www.googleapis.com/*' => \Illuminate\Support\Facades\Http::failedConnection('cURL error 28: Operation timed out'),
        ]);
        try {
            $f->fetch('abc', 30);
            $this->fail('should have thrown');
        } catch (\App\Services\Sheet\SyncException $e) {
            $this->assertTrue($e->transient);
            $this->assertStringContainsString('longer than 30 seconds', $e->getMessage());
        }
        $drive = collect(\Illuminate\Support\Facades\Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'drive/v3/files/abc'))->count();
        $this->assertSame(1, $drive, 'no second try: the next scheduled check is the retry');
    }
}
