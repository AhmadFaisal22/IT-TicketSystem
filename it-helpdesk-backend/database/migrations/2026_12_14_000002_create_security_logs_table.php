<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_logs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('created_at')->index();
            $table->string('action', 50)->index();
            $table->string('result', 12)->index();
            $table->ipAddress('ip_address')->nullable()->index();
            // Keep the history after account deletion without copying credentials.
            foreach (['actor', 'target'] as $party) {
                $table->unsignedBigInteger($party.'_id')->nullable()->index();
                $table->string($party.'_name')->nullable();
            }
            $table->string('previous_role', 20)->nullable();
            $table->string('new_role', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_logs');
    }
};
