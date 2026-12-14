<?php

namespace Tests\Feature;

use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class SecurityLogTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/admin/security-logs';

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Operations', 'active' => true]);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_only_admins_can_read_or_export_the_audit_trail(): void
    {
        foreach ([self::URL, self::URL.'/export'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        foreach (['user', 'it_staff'] as $role) {
            $actor = User::factory()->create(['role' => $role]);
            Sanctum::actingAs($actor);
            $this->getJson(self::URL)->assertForbidden();
            $this->getJson(self::URL.'/export')->assertForbidden();
            $this->assertDatabaseHas('security_logs', ['actor_id' => $actor->id, 'action' => 'access_denied', 'result' => 'blocked']);
        }

        $this->admin();
        $this->getJson(self::URL)->assertOk()->assertJsonPath('total', 4);
        $this->postJson(self::URL, [])->assertStatus(405);
    }

    public function test_login_failures_and_rate_limit_are_recorded_without_request_secrets(): void
    {
        $user = User::factory()->create(['active' => true, 'email_verified_at' => now()]);
        for ($i = 0; $i < 7; $i++) {
            $this->withHeader('X-Forwarded-For', '192.0.2.123')
                ->postJson('/api/auth/login?code=should-not-log', [
                    'email' => $user->email, 'password' => 'should-not-log', 'secret' => 'should-not-log',
                ])->assertStatus($i < 5 ? 401 : 429);
        }

        $this->assertSame(5, SecurityLog::where('action', 'login')->where('result', 'failed')
            ->whereNull('actor_id')->where('target_id', $user->id)->count());
        $this->assertSame(1, SecurityLog::where('action', 'rate_limited')->count());
        $stored = SecurityLog::all()->toJson();
        foreach ([$user->email, 'should-not-log', '192.0.2.123', $user->password] as $private) {
            $this->assertStringNotContainsString($private, $stored);
        }
    }

    public function test_admin_role_changes_and_deactivation_keep_actor_and_account_after_deletion(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['active' => true, 'role' => 'user', 'name' => 'Paula'])->refresh();
        $target->createToken('external');
        $url = '/api/users/'.$target->id;
        $this->putJson($url, [
            'name' => $target->name, 'email' => $target->email, 'role' => 'it_staff',
        ])->assertOk();
        $this->assertSame($target->session_version + 1, $target->fresh()->session_version);
        $this->assertSame(0, $target->tokens()->count());
        $this->patchJson($url.'/toggle-active')->assertOk();
        $this->patchJson($url.'/toggle-active')->assertOk();
        $this->deleteJson($url)->assertOk();
        foreach (['role_changed', 'user_disabled', 'user_enabled', 'user_deleted'] as $action) {
            $this->assertDatabaseHas('security_logs', [
                'actor_id' => $admin->id, 'target_id' => $target->id, 'target_name' => 'Paula',
                'action' => $action, 'result' => 'success',
            ]);
        }
        $this->assertDatabaseHas('security_logs', ['action' => 'role_changed', 'previous_role' => 'user', 'new_role' => 'it_staff']);
    }

    public function test_filters_counts_pagination_and_localized_export_cover_the_same_events(): void
    {
        $actor = $this->admin();
        $target = User::factory()->create(['name' => '=1+2']);
        $request = Request::create('/', 'GET', server: ['REMOTE_ADDR' => '2001:db8::12']);
        $this->freezeTime();
        foreach (range(1, 26) as $i) {
            SecurityLog::record($request, 'login', 'failed', target: $target);
        }
        SecurityLog::record($request, 'login', actor: $target);
        SecurityLog::record($request, 'logout', actor: $target);
        SecurityLog::record(request(), 'login', actor: $actor);
        $filters = [
            'ip' => '2001:db8::12', 'user' => '#'.$target->id, 'action' => 'login', 'result' => 'failed',
            'from' => now()->subHour()->format('Y-m-d\TH:i:s.v\Z'), 'until' => now()->addHour()->format('Y-m-d\TH:i:s.v\Z'),
        ];
        $this->getJson(self::URL.'?'.http_build_query($filters))->assertOk()
            ->assertJsonCount(25, 'data')->assertJsonPath('total', 26)->assertJsonPath('last_page', 2)
            ->assertJsonPath('counts.failed', 26)->assertJsonPath('counts.success', 1);
        $this->getJson(self::URL.'?'.http_build_query($filters + ['page' => 2]))
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::URL.'?user=opeRATions')->assertOk()->assertJsonPath('total', 1);
        $this->getJson(self::URL.'?user=%25')->assertOk()->assertJsonPath('total', 0);
        $this->getJson(self::URL.'?until='.urlencode($filters['from']))->assertOk()->assertJsonPath('total', 0);
        $this->getJson(self::URL.'?action=unknown&ip=localhost&result=invalid')->assertUnprocessable()
            ->assertJsonValidationErrors(['action', 'ip', 'result']);

        $response = $this->getJson(self::URL.'/export?'.http_build_query($filters + ['locale' => 'zh']))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            $sheet = IOFactory::load($file)->getActiveSheet();
            $this->assertSame(27, $sheet->getHighestRow());
            $this->assertSame('密码登录', $sheet->getCell('D2')->getValue());
            $this->assertSame('失败', $sheet->getCell('J2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('F2')->getDataType());
            $this->assertSame('=1+2', $sheet->getCell('F2')->getValue());
        } finally {
            unlink($file);
        }
        $this->assertDatabaseHas('security_logs', ['action' => 'logs_exported', 'actor_id' => $actor->id]);
    }

    public function test_large_exports_are_rejected_instead_of_silently_truncated(): void
    {
        $this->admin();
        $record = ['created_at' => now(), 'action' => 'login', 'result' => 'success'];
        foreach (array_chunk(array_fill(0, 5001, $record), 250) as $batch) {
            DB::table('security_logs')->insert($batch);
        }
        $this->getJson(self::URL)->assertOk()->assertJsonPath('total', 5001)->assertJsonPath('export_limit', 5000);
        $this->getJson(self::URL.'/export')->assertUnprocessable();
        $this->assertDatabaseMissing('security_logs', ['action' => 'logs_exported']);
    }

    public function test_expired_entries_are_hidden_then_pruned_and_failed_jobs_do_not_expose_the_exception(): void
    {
        $this->admin();
        DB::table('security_logs')->insert([
            'created_at' => now()->subDays(91), 'action' => 'login', 'result' => 'failed',
        ]);
        event(new JobFailed('database', $this->createStub(Job::class), new \RuntimeException('private email contents')));
        $this->getJson(self::URL)->assertOk()->assertJsonPath('retention_days', 90)
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.action', 'queue_failed')
            ->assertDontSee('private email contents');
        $this->artisan('helpdesk:prune-security-logs')->assertSuccessful();
        $this->assertDatabaseCount('security_logs', 1);
        $this->assertDatabaseHas('security_logs', ['action' => 'queue_failed', 'result' => 'failed']);
    }
}
