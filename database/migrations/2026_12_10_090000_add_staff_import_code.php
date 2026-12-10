<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->string('import_code', 40)->nullable();
            $table->char('import_code_key', 64)->nullable();
            $table->unique(['department_id', 'import_code_key'], 'people_department_import_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table): void {
            $table->dropUnique('people_department_import_code_unique');
            $table->dropColumn(['import_code', 'import_code_key']);
        });
    }
};
