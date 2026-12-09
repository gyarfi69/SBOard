<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->json('time_segments')->nullable();
            $table->index(['person_id', 'shift_id']);
        });
        Schema::table('absences', function (Blueprint $table): void {
            $table->string('credit_code', 20)->nullable();
            $table->unsignedSmallInteger('credit_minutes')->default(0);
        });
        Schema::create('work_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedInteger('target_minutes');
            $table->index(['person_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_periods');
        Schema::table('absences', fn (Blueprint $table) => $table->dropColumn(['credit_code', 'credit_minutes']));
        Schema::table('assignments', function (Blueprint $table): void {
            $table->dropIndex(['person_id', 'shift_id']);
            $table->dropColumn('time_segments');
        });
    }
};
