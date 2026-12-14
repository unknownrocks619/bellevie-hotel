<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadActivityFile;
use App\Models\User;
use App\Services\LeadFiles;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Files (photos / PDFs) attached to a lead's activity log, kept as private Cloudinary assets. */
class LeadActivityFilesTest extends TestCase
{
    use DatabaseTransactions;

    public array $pushed = [];
    public bool $fail = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $t = $this;
        $this->app->instance(LeadFiles::class, new class($t) extends LeadFiles {
            public function __construct(private $t) {}
            protected function push(UploadedFile $file, string $folder): array
            {
                if ($this->t->fail) {
                    throw new \RuntimeException('cloudinary down');
                }
                $id = $folder . '/' . uniqid();
                $this->t->pushed[] = $id;
                return ['public_id' => $id, 'resource_type' => 'image', 'format' => strtolower($file->getClientOriginalExtension()), 'bytes' => $file->getSize()];
            }
            public function signedUrl(LeadActivityFile $f): string { return 'https://api.cloudinary.test/private/' . $f->public_id; }
            protected function remove(string $publicId, string $resourceType): void { $this->t->pushed = array_values(array_diff($this->t->pushed, [$publicId])); }
        });
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('af') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function lead(): Lead
    {
        return Lead::create(['contact_name' => 'Ram', 'email' => 'ram@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm']);
    }

    private function log(Lead $lead, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user())->post(route('admin.leads.activity', $lead), $data + ['type' => 'call']);
    }

    public function test_log_a_note_with_files(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => 'Signed copy came by post', 'files' => [
            UploadedFile::fake()->createWithContent('letter.pdf', '%PDF-1.4 x'), UploadedFile::fake()->image('envelope.jpg'),
        ]])->assertSessionHas('success');

        $a = $lead->activities()->first();
        $this->assertSame('Signed copy came by post', $a->body);
        $this->assertCount(2, $a->files);
        $this->assertSame('letter.pdf', $a->files[0]->name);
        $this->assertStringContainsString('/lead-files/', $a->files[0]->public_id);
        $this->assertTrue($a->files[0]->isPdf());
        $this->assertSame('contacted', $lead->fresh()->status); // a call still moves New → Contacted
    }

    public function test_a_file_alone_is_enough(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => '', 'type' => 'note', 'files' => [UploadedFile::fake()->image('card.png')]])->assertSessionHas('success');
        $a = $lead->activities()->first();
        $this->assertNull($a->body);
        $this->assertCount(1, $a->files);
    }

    public function test_needs_text_or_a_file(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => '  '])->assertSessionHasErrors('body');
        $this->assertSame(0, $lead->activities()->count());
    }

    public function test_only_photos_and_pdfs_up_to_the_limits(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => 'x', 'files' => [UploadedFile::fake()->createWithContent('run.exe', 'MZ')]])->assertSessionHasErrors('files.0');
        $this->log($lead, ['body' => 'x', 'files' => [UploadedFile::fake()->create('big.pdf', LeadFiles::MAX_KB + 1, 'application/pdf')]])->assertSessionHasErrors('files.0');
        $many = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, LeadFiles::MAX_FILES + 1));
        $this->log($lead, ['body' => 'x', 'files' => $many])->assertSessionHasErrors('files');
        $this->assertSame(0, $lead->activities()->count());
    }

    public function test_a_failed_upload_logs_nothing_and_keeps_no_stray_files(): void
    {
        $lead = $this->lead();
        $this->fail = true;
        $this->log($lead, ['body' => 'will fail', 'files' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHas('error');
        $this->assertSame(0, $lead->activities()->count());
        $this->assertSame([], $this->pushed);
    }

    public function test_open_a_file_redirects_to_a_signed_private_link(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => 'x', 'files' => [UploadedFile::fake()->image('a.jpg')]]);
        $f = $lead->activities()->first()->files()->first();
        $this->actingAs($this->user())->get(route('admin.leads.activity-files.show', [$lead, $f]))
            ->assertRedirect('https://api.cloudinary.test/private/' . $f->public_id);
    }

    public function test_a_file_cannot_be_opened_through_another_lead(): void
    {
        $lead = $this->lead();
        $other = $this->lead();
        $this->log($lead, ['body' => 'x', 'files' => [UploadedFile::fake()->image('a.jpg')]]);
        $f = $lead->activities()->first()->files()->first();
        $this->actingAs($this->user())->get(route('admin.leads.activity-files.show', [$other, $f]))->assertNotFound();
    }

    public function test_opening_needs_lead_view_and_logging_needs_edit(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => 'x', 'files' => [UploadedFile::fake()->image('a.jpg')]]);
        $f = $lead->activities()->first()->files()->first();

        $nobody = $this->user('staff', ['documents.view']);
        $this->actingAs($nobody)->get(route('admin.leads.activity-files.show', [$lead, $f]))->assertForbidden();
        $viewer = $this->user('staff', ['leads.view', 'leads.view_all']);
        $this->actingAs($viewer)->get(route('admin.leads.activity-files.show', [$lead, $f]))->assertRedirect();
        $this->log($lead, ['body' => 'nope', 'files' => [UploadedFile::fake()->image('b.jpg')]], $viewer)->assertForbidden();
    }

    public function test_timeline_shows_the_files_and_the_composer_has_the_button(): void
    {
        $lead = $this->lead();
        $this->log($lead, ['body' => 'Photo of the hall', 'files' => [UploadedFile::fake()->image('hall.jpg')]]);
        $f = $lead->activities()->first()->files()->first();
        // The composer is on the Overview (under the enquiry card); the timeline is the Activity tab, fetched when it is opened.
        $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('Attach files')->assertSee('multipart/form-data', false);
        $this->actingAs($this->user())->get(route('admin.leads.tab-activity', $lead))->assertOk()
            ->assertSee('hall.jpg')->assertSee(route('admin.leads.activity-files.show', [$lead, $f]), false);
    }
}
