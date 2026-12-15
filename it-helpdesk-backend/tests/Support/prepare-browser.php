<?php

use App\Models\Department;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

// Refuse to run migrations except on a brand-new, uniquely named local file.
$file = config('database.connections.sqlite.database');
if (! $app->environment('browser-test') || PHP_SAPI !== 'cli'
    || config('database.default') !== 'sqlite' || config('database.connections.sqlite.url')
    || realpath(dirname($file)) !== realpath(sys_get_temp_dir())
    || ! preg_match('/^helpdesk-browser-[a-f0-9-]{36}\.sqlite$/', basename($file))
    || ! getenv('HELPDESK_BROWSER_PASSWORD') || ! ($handle = fopen($file, 'x'))) {
    throw new RuntimeException('Expected an isolated browser test database.');
}
fclose($handle);
if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Could not initialize the browser test database.');
}

$admin = User::factory()->create([
    'name' => 'Browser fixture', 'email' => 'session@example.test',
    'email_verified_at' => now(), 'password' => getenv('HELPDESK_BROWSER_PASSWORD'),
    'role' => 'admin', 'active' => true,
]);

$department = Department::create(['name' => 'Operations', 'name_zh' => '运营部']);
User::factory()->create(['name' => 'IT colleague', 'role' => 'it_staff', 'active' => true]);
Ticket::create([
    'title' => 'Browser transfer test', 'description' => 'Printer offline',
    'department_id' => $department->id, 'created_by' => $admin->id, 'assigned_to' => $admin->id,
]);
