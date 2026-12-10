<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('absences', fn (Blueprint $table) => $table->string('shift_scope', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('absences', fn (Blueprint $table) => $table->dropColumn('shift_scope'));
    }
};
