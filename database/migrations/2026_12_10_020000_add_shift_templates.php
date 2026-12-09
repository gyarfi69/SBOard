<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shift_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 120);
            $table->string('area', 120);
            $table->json('weekdays');
            $table->char('start_time', 5);
            $table->char('end_time', 5);
            $table->unsignedTinyInteger('doctor_minimum');
            $table->unsignedTinyInteger('nurse_minimum');
            $table->json('required_skills');
            $table->boolean('night')->default(false);
            $table->boolean('supervisor_required')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('version')->default(0);
        });
        Schema::table('shifts', function (Blueprint $table): void {
            $table->foreignId('template_id')->nullable()->constrained('shift_templates');
            $table->date('template_day')->nullable();
            $table->boolean('supervisor_required')->default(false);
            $table->unique(['template_id', 'template_day']);
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table): void {
            $table->dropForeign(['template_id']);
            $table->dropUnique(['template_id', 'template_day']);
            $table->dropColumn(['template_id', 'template_day', 'supervisor_required']);
        });
        Schema::dropIfExists('shift_templates');
    }
};
