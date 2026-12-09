<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 120);
        });
        Schema::create('department_users', function (Blueprint $table): void {
            $table->foreignId('department_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('role', 20);
            $table->primary(['department_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('staff_identities', fn (Blueprint $table) => $table->id());
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_superadmin')->default(false));

        $sbo = DB::table('departments')->insertGetId(['slug' => 'sbo', 'name' => 'Sürgősségi betegellátó osztály']);
        foreach (['people', 'shift_templates', 'shifts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('department_id')->default($sbo)->constrained());
        }
        Schema::table('people', function (Blueprint $table): void {
            $table->foreignId('staff_identity_id')->nullable()->constrained();
            $table->boolean('active')->default(true);
            $table->unique(['department_id', 'staff_identity_id']);
        });
        DB::table('users')->orderBy('id')->eachById(function ($user) use ($sbo) {
            DB::table('department_users')->insert(['department_id' => $sbo, 'user_id' => $user->id, 'role' => 'planner']);
        });
        DB::table('people')->orderBy('id')->eachById(function ($person) {
            $identity = DB::table('staff_identities')->insertGetId(['id' => null]);
            DB::table('people')->where('id', $person->id)->update(['staff_identity_id' => $identity]);
        });
    }

    public function down(): void
    {
        if (DB::table('departments')->count() > 1) {
            throw new RuntimeException('Restore a backup to remove department isolation after creating additional departments.');
        }
        Schema::table('people', function (Blueprint $table): void {
            $table->dropUnique(['department_id', 'staff_identity_id']);
            $table->dropConstrainedForeignId('staff_identity_id');
            $table->dropColumn('active');
        });
        foreach (['people', 'shift_templates', 'shifts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('department_id'));
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_superadmin'));
        Schema::dropIfExists('staff_identities');
        Schema::dropIfExists('department_users');
        Schema::dropIfExists('departments');
    }
};
