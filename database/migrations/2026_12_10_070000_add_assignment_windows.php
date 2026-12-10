<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->unsignedSmallInteger('presence_from')->nullable();
            $table->unsignedSmallInteger('presence_until')->nullable();
            $table->string('position_label', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('assignments', fn (Blueprint $table) => $table->dropColumn(['presence_from', 'presence_until', 'position_label']));
    }
};
