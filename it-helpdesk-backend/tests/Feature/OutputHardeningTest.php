<?php

namespace Tests\Feature;

use App\Exports\AssetsExport;
use App\Exports\TicketsExport;
use App\Models\Asset;
use App\Models\Comment;
use App\Models\Department;
use App\Models\ResourceFile;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Text typed by one user must stay text when it is shown to someone else:
 * in emails, in spreadsheet exports and in API responses.
 */
class OutputHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeTicket(User $creator, array $attributes = []): Ticket
    {
        $department = Department::firstOrCreate(['name' => 'IT'], ['name_zh' => 'IT部']);

        return Ticket::create($attributes + [
            'title'         => 'Broken laptop',
            'description'   => 'It will not boot',
            'status'        => 'open',
            'priority'      => 'medium',
            'department_id' => $department->id,
            'created_by'    => $creator->id,
        ]);
    }

    /** Cell data type of the first data row's column, read back from a real .xlsx. */
    private function exportedCellType(object $export, string $cell): string
    {
        $file = tempnam(sys_get_temp_dir(), 'export') . '.xlsx';
        file_put_contents($file, Excel::raw($export, ExcelFormat::XLSX));

        try {
            return IOFactory::load($file)->getActiveSheet()->getCell($cell)->getDataType();
        } finally {
            @unlink($file);
        }
    }

    public function test_ticket_title_cannot_plant_a_link_in_notification_emails(): void
    {
        $creator = User::factory()->create();
        $ticket = $this->makeTicket($creator, ['title' => '[Reset your password](https://evil.example/login)']);

        $html = (string) (new TicketCreated($ticket))->toMail($creator)->render();

        $this->assertStringNotContainsString('href="https://evil.example/login"', $html);
        $this->assertStringContainsString('Reset your password', $html);
    }

    public function test_ticket_export_writes_formula_like_titles_as_plain_text(): void
    {
        $this->makeTicket(User::factory()->create(), ['title' => '=HYPERLINK("https://evil.example","Open me")']);

        $type = $this->exportedCellType(new TicketsExport(Ticket::query()), 'B2');

        $this->assertSame(DataType::TYPE_STRING, $type);
    }

    public function test_asset_export_writes_formula_like_notes_as_plain_text(): void
    {
        Asset::factory()->create(['notes' => '=cmd|\' /C calc\'!A0']);

        $type = $this->exportedCellType(new AssetsExport(Asset::query()), 'L2');

        $this->assertSame(DataType::TYPE_STRING, $type);
    }

    public function test_attachment_json_does_not_expose_where_the_file_is_stored(): void
    {
        Storage::fake('local');
        $creator = User::factory()->create();
        $ticket = $this->makeTicket($creator);
        $ticket->attachments()->create([
            'user_id' => $creator->id, 'filename' => 'a1b2c3.pdf', 'original_name' => 'report.pdf',
            'mime_type' => 'application/pdf', 'size' => 9, 'path' => 'ticket-attachments/a1b2c3.pdf',
        ]);
        Sanctum::actingAs($creator);

        $attachment = $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->json('attachments.0');

        $this->assertSame('report.pdf', $attachment['original_name']);
        $this->assertArrayHasKey('url', $attachment);
        $this->assertArrayNotHasKey('path', $attachment);
        $this->assertArrayNotHasKey('filename', $attachment);
    }

    public function test_resource_file_json_does_not_expose_where_the_file_is_stored(): void
    {
        ResourceFile::create([
            'key' => 'onboarding_template', 'original_name' => 'Onboarding.xlsx', 'path' => 'resources/x9y8z7.xlsx',
            'mime_type' => 'application/vnd.ms-excel', 'size' => 10,
        ]);
        Sanctum::actingAs(User::factory()->create());

        $json = $this->getJson('/api/resources/onboarding_template')->assertOk()->json();

        $this->assertSame('Onboarding.xlsx', $json['original_name']);
        $this->assertArrayNotHasKey('path', $json);
    }

    public function test_asset_purchase_link_must_be_a_web_address(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'it_staff']));
        $asset = ['name' => 'Dell Latitude 5440', 'category' => 'Laptop'];

        $this->postJson('/api/assets', $asset + ['asset_tag' => 'T-001', 'purchase_link' => 'javascript:alert(document.cookie)'])
            ->assertStatus(422)->assertJsonValidationErrors('purchase_link');

        $created = $this->postJson('/api/assets', $asset + ['asset_tag' => 'T-002', 'purchase_link' => 'https://shop.example/item/42'])
            ->assertCreated();

        $this->putJson('/api/assets/' . $created->json('id'), ['purchase_link' => 'data:text/html,<script>alert(1)</script>'])
            ->assertStatus(422)->assertJsonValidationErrors('purchase_link');
    }

    public function test_asset_import_rejects_oversized_files(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'it_staff']));

        $this->postJson('/api/assets/import', ['file' => UploadedFile::fake()->create('assets.xlsx', 6 * 1024)])
            ->assertStatus(422)->assertJsonValidationErrors('file');
    }

    public function test_a_comment_can_only_be_deleted_through_its_own_ticket(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ticket = $this->makeTicket($admin);
        $otherTicket = $this->makeTicket($admin);
        $comment = Comment::create(['ticket_id' => $ticket->id, 'user_id' => $admin->id, 'body' => 'Keep me']);
        Sanctum::actingAs($admin);

        $this->deleteJson("/api/tickets/{$otherTicket->id}/comments/{$comment->id}")->assertNotFound();

        $this->assertDatabaseHas('comments', ['id' => $comment->id]);
    }

    public function test_ticket_creator_cannot_see_that_an_internal_note_was_added(): void
    {
        $creator = User::factory()->create(['role' => 'user']);
        $staff = User::factory()->create(['role' => 'it_staff']);
        $ticket = $this->makeTicket($creator);

        Sanctum::actingAs($staff);
        $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'Internal: user error', 'is_internal' => true])->assertCreated();
        $this->postJson("/api/tickets/{$ticket->id}/comments", ['body' => 'We are on it'])->assertCreated();
        $staffView = $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->json('histories');

        Sanctum::actingAs($creator);
        $creatorView = $this->getJson("/api/tickets/{$ticket->id}")->assertOk()->json('histories');

        $commented = fn (array $histories) => count(array_filter($histories, fn ($h) => $h['action'] === 'commented'));
        $this->assertSame(2, $commented($staffView));
        $this->assertSame(1, $commented($creatorView));
    }
}
