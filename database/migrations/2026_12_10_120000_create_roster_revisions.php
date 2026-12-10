<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roster_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained();
            $table->date('month');
            $table->char('signature', 64);
            $table->json('snapshot');
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('prepared_at');
            foreach (['medical', 'nursing'] as $group) {
                $table->foreignId($group.'_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp($group.'_at')->nullable();
            }
            $table->unsignedInteger('version')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->unique(['department_id', 'month', 'version']);
            $table->index(['department_id', 'month', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_revisions');
    }
};
