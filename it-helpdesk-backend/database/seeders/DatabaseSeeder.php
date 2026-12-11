<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\SlaPolicy;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Demo accounts (email => role). Created in local/testing environments only. */
    public const DEMO_ACCOUNTS = [
        'admin@helpdesk.local' => 'admin',
        'staff@helpdesk.local' => 'it_staff',
    ];

    /** Shared, publicly known demo password. See helpdesk:secure-demo-accounts. */
    public const DEMO_PASSWORD = 'password';

    public function run(): void
    {
        // Departments
        $departments = [
            ['name' => 'IT',          'name_zh' => '信息技术部', 'description' => 'Information Technology'],
            ['name' => 'HR',          'name_zh' => '人力资源部', 'description' => 'Human Resources'],
            ['name' => 'Finance',     'name_zh' => '财务部',     'description' => 'Finance & Accounting'],
            ['name' => 'Operations',  'name_zh' => '运营部',     'description' => 'Operations'],
            ['name' => 'Sales',       'name_zh' => '销售部',     'description' => 'Sales & Marketing'],
            ['name' => 'Management',  'name_zh' => '管理层',     'description' => 'Senior Management'],
        ];

        foreach ($departments as $dept) {
            Department::firstOrCreate(['name' => $dept['name']], $dept);
        }

        $itDept = Department::where('name', 'IT')->first();

        // Global SLA policies (department_id = null = default for all)
        $slaPolicies = [
            ['department_id' => null, 'priority' => 'critical', 'response_hours' => 1,  'resolution_hours' => 4],
            ['department_id' => null, 'priority' => 'high',     'response_hours' => 4,  'resolution_hours' => 8],
            ['department_id' => null, 'priority' => 'medium',   'response_hours' => 8,  'resolution_hours' => 24],
            ['department_id' => null, 'priority' => 'low',      'response_hours' => 24, 'resolution_hours' => 72],
        ];

        foreach ($slaPolicies as $policy) {
            SlaPolicy::firstOrCreate(
                ['department_id' => $policy['department_id'], 'priority' => $policy['priority']],
                $policy
            );
        }

        if (app()->environment('local', 'testing')) {
            $this->seedDemoData($itDept);
        } else {
            $this->command?->warn('Demo accounts and sample assets were skipped (not a local environment).');
            $this->command?->line('Create the first administrator with: php artisan helpdesk:create-admin');
        }
    }

    /**
     * Demo sign-ins and sample assets for local development only. The password
     * is public knowledge (it is in this file), so these must never exist on a
     * server other people can reach.
     */
    private function seedDemoData(?Department $itDept): void
    {
        foreach (self::DEMO_ACCOUNTS as $email => $role) {
            if (User::where('email', $email)->exists()) {
                continue;
            }

            $user = new User([
                'name'          => $role === 'admin' ? 'Admin User' : 'IT Staff',
                'email'         => $email,
                'password'      => self::DEMO_PASSWORD, // hashed by the model cast
                'role'          => $role,
                'department_id' => $itDept?->id,
                'locale'        => 'en',
                'active'        => true,
            ]);
            // Not mass-assignable; without it the account cannot sign in.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $this->call(AssetSeeder::class);
    }
}
