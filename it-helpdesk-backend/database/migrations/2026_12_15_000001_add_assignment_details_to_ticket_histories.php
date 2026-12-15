<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_histories', function (Blueprint $table) {
            // Retain the identities even when an account is renamed or removed.
            $table->unsignedBigInteger('old_assignee_id')->nullable();
            $table->unsignedBigInteger('new_assignee_id')->nullable();
            $table->text('reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_histories', function (Blueprint $table) {
            $table->dropColumn(['old_assignee_id', 'new_assignee_id', 'reason']);
        });
    }
};
