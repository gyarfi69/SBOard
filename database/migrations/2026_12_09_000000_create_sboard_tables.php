<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email', 190)->unique();
            $table->string('password');
            $table->string('theme')->default('system');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('people', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('role');
            $table->boolean('supervisor')->default(false);
            $table->json('skills');
            $table->unsignedSmallInteger('minimum_hours')->nullable();
            $table->unsignedSmallInteger('maximum_hours')->nullable();
        });
        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->string('label');
            $table->string('area');
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at');
            $table->boolean('night')->default(false);
            $table->unsignedTinyInteger('doctor_minimum');
            $table->unsignedTinyInteger('nurse_minimum');
            $table->json('required_skills');
            $table->unsignedInteger('version')->default(0);
        });
        Schema::create('assignments', function (Blueprint $table): void {
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people');
            $table->primary(['shift_id', 'person_id']);
        });
        Schema::create('absences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people');
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at');
        });
    }

    public function down(): void
    {
        foreach (['absences', 'assignments', 'shifts', 'people', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
