<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roster_import_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->unsignedBigInteger('draft_id');
            $table->unsignedInteger('draft_version');
            $table->date('month');
            $table->char('fingerprint', 64)->unique();
            $table->json('operations');
            $table->timestamp('created_at');
            $table->index(['department_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_import_transfers');
    }
};
