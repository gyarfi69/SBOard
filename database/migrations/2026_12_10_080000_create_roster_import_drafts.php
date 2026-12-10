<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roster_import_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->longText('payload');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['department_id', 'user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_import_drafts');
    }
};
