<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The department approval chain was removed. Tickets now go straight to the
 * IT queue, so the two approval-only statuses and both approval tables go away.
 */
return new class extends Migration
{
    private const STATUSES = "'open','in_progress','pending','resolved','closed'";
    private const STATUSES_WITH_APPROVAL = "'pending_approval','open','in_progress','pending','resolved','closed','rejected'";

    public function up(): void
    {
        // Tickets still waiting for approval enter the IT queue; rejected ones are closed.
        DB::table('tickets')->where('status', 'pending_approval')->update(['status' => 'open']);
        DB::table('tickets')->where('status', 'rejected')->update([
            'status'    => 'closed',
            'closed_at' => DB::raw('COALESCE(closed_at, updated_at, CURRENT_TIMESTAMP)'),
        ]);

        // "Please approve" notifications ask for an action that no longer exists.
        DB::table('notifications')
            ->where('type', 'App\\Notifications\\TicketApprovalRequested')
            ->delete();

        Schema::dropIfExists('ticket_approvals');
        Schema::dropIfExists('approval_levels');

        // SQLite keeps its wider CHECK: narrowing it means rebuilding the tickets
        // table, and the API no longer accepts the removed statuses anyway.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_status_check;');
            DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN (' . self::STATUSES . '));');
        }
    }

    /** Restores the schema only; approval records and the original ticket statuses are not recoverable. */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_status_check;');
            DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN (' . self::STATUSES_WITH_APPROVAL . '));');
        }

        Schema::create('approval_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->unsignedTinyInteger('level_order')->default(1);
            $table->foreignId('approver_id')->constrained('users');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ticket_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('approval_level_id')->constrained('approval_levels')->cascadeOnDelete();
            $table->unsignedTinyInteger('level_order');
            $table->foreignId('approver_id')->constrained('users');
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });
    }
};
