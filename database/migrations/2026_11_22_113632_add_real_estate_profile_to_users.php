<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->timestamps();
        });

        foreach (['normal_user', 'owner', 'company', 'developer', 'admin'] as $role) {
            DB::table('roles')->insert(['id' => (string) Str::uuid7(), 'name' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique();
            $table->string('phone', 32)->nullable();
            $table->string('role')->default('normal_user');
            $table->boolean('is_verified')->default(false);
            $table->foreign('role')->references('name')->on('roles');
        });

        DB::table('users')->select('id')->whereNull('uuid')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update(['uuid' => (string) Str::uuid7()]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role']);
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'phone', 'role', 'is_verified']);
        });

        Schema::dropIfExists('roles');
    }
};
