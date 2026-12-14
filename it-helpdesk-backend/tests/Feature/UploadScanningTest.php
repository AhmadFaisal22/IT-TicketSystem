<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\ResourceFile;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Scanning\ClamAvScanner;
use App\Services\Scanning\NullScanner;
use App\Services\Scanning\Scanner;
use App\Services\Scanning\ScannerUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Every endpoint that accepts a file passes it through the virus scanner
 * before anything is stored.
 */
class UploadScanningTest extends TestCase
{
    use RefreshDatabase;

    private const MARKER = 'FAKE-VIRUS-MARKER';

    private Department $it;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->it = Department::create(['name' => 'IT', 'name_zh' => 'IT部', 'active' => true]);
        $this->staff = User::factory()->create([
            'role' => 'it_staff', 'department_id' => $this->it->id, 'email_verified_at' => now(), 'active' => true,
        ]);

        // Stands in for clamd: flags any file that contains the marker.
        $this->app->instance(Scanner::class, new class implements Scanner
        {
            public function scan(string $path): ?string
            {
                return str_contains((string) file_get_contents($path), 'FAKE-VIRUS-MARKER') ? 'Test.Malware' : null;
            }
        });
    }

    private function infected(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::MARKER);
    }

    private function clean(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, 'harmless bytes');
    }

    private function ticketPayload(UploadedFile $file): array
    {
        return [
            'title' => 'Printer down', 'description' => 'It will not print', 'priority' => 'medium',
            'department_id' => $this->it->id, 'assigned_to' => $this->staff->id,
            'attachments' => [$file],
        ];
    }

    private function ticket(): Ticket
    {
        return Ticket::create([
            'title' => 'Broken laptop', 'description' => 'It will not boot', 'status' => 'open',
            'priority' => 'medium', 'department_id' => $this->it->id, 'created_by' => $this->staff->id,
        ]);
    }

    private function assertNothingStored(): void
    {
        $this->assertSame(0, Attachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_combined_attachment_limit_is_checked_before_saving_any_files(): void
    {
        Sanctum::actingAs($this->staff);
        $ticket = $this->ticket();
        $asset = Asset::factory()->create();
        $files = [
            UploadedFile::fake()->create('first.pdf', 10240),
            UploadedFile::fake()->create('second.pdf', 10240),
            UploadedFile::fake()->create('over.pdf', 1),
        ];

        $payload = ['attachments' => $files];
        $this->postJson('/api/tickets', $payload + $this->ticketPayload($files[0]))
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->postJson("/api/tickets/{$ticket->id}/comments", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->postJson("/api/assets/{$asset->id}/attachments", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->assertNothingStored();
        $this->assertDatabaseCount('tickets', 1);
        $this->assertDatabaseCount('comments', 0);

        $this->postJson("/api/assets/{$asset->id}/attachments", ['attachments' => array_slice($files, 0, 2)])
            ->assertCreated();
        $this->assertDatabaseCount('attachments', 2);
    }

    public function test_a_new_ticket_with_an_infected_attachment_is_refused(): void
    {
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/tickets', $this->ticketPayload($this->infected('photo.pdf')))
            ->assertStatus(422)->assertJsonValidationErrors('attachments.0');

        $this->assertSame(0, Ticket::count());
        $this->assertNothingStored();
    }

    public function test_a_new_ticket_with_a_clean_attachment_is_accepted(): void
    {
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/tickets', $this->ticketPayload($this->clean('photo.pdf')))->assertCreated();

        $this->assertSame(1, Attachment::count());
    }

    public function test_a_comment_with_an_infected_attachment_is_refused(): void
    {
        Sanctum::actingAs($this->staff);
        $ticket = $this->ticket();

        $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'see file', 'attachments' => [$this->infected('log.pdf')]])
            ->assertStatus(422)->assertJsonValidationErrors('attachments.0');

        $this->assertSame(0, $ticket->comments()->count());
        $this->assertNothingStored();
    }

    public function test_an_infected_asset_attachment_is_refused(): void
    {
        Sanctum::actingAs($this->staff);
        $asset = Asset::factory()->create();

        $this->postJson("/api/assets/{$asset->id}/attachments", ['attachments' => [$this->infected('invoice.pdf')]])
            ->assertStatus(422)->assertJsonValidationErrors('attachments.0');

        $this->assertNothingStored();
    }

    public function test_an_infected_asset_import_file_is_refused(): void
    {
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/assets/import', ['file' => $this->infected('assets.csv')])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(0, Asset::count());
    }

    public function test_an_infected_resource_file_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]));

        $this->postJson('/api/resources/onboarding_template', ['file' => $this->infected('template.xlsx')])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $this->assertSame(0, ResourceFile::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_uploads_are_refused_while_the_scanner_cannot_be_reached(): void
    {
        $this->app->instance(Scanner::class, new class implements Scanner
        {
            public function scan(string $path): ?string
            {
                throw new ScannerUnavailable('connection refused');
            }
        });
        Sanctum::actingAs($this->staff);

        $response = $this->postJson('/api/tickets', $this->ticketPayload($this->clean('photo.pdf')));

        $response->assertStatus(422)->assertJsonValidationErrors('attachments.0');
        $this->assertStringContainsString('scanner', $response->json('errors')['attachments.0'][0]);
        $this->assertNothingStored();
    }

    public function test_a_file_of_the_wrong_type_is_turned_away_before_it_is_scanned(): void
    {
        $scanned = false;
        $this->app->instance(Scanner::class, new class($scanned) implements Scanner
        {
            public function __construct(private bool &$scanned) {}

            public function scan(string $path): ?string
            {
                $this->scanned = true;

                return null;
            }
        });
        Sanctum::actingAs($this->staff);

        $this->postJson('/api/tickets', $this->ticketPayload($this->clean('tool.exe')))->assertStatus(422);

        $this->assertFalse($scanned);
    }

    public function test_scanning_is_off_until_a_clamav_host_is_configured(): void
    {
        $this->app->forgetInstance(Scanner::class);

        config(['services.clamav.host' => null]);
        $this->assertInstanceOf(NullScanner::class, $this->app->make(Scanner::class));

        config(['services.clamav.host' => 'clamav']);
        $this->assertInstanceOf(ClamAvScanner::class, $this->app->make(Scanner::class));
    }
}
