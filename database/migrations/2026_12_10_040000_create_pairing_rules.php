<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pairing_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('department_id')->constrained();
            $table->foreignId('first_person_id')->constrained('people');
            $table->foreignId('second_person_id')->constrained('people');
            $table->string('kind', 12);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['department_id', 'active', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pairing_rules');
    }
};
