<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique();
            $table->enum('role', ['admin', 'petugas', 'peminjam'])->default('peminjam');
            $table->string('kelompok', 30)->nullable();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
        });

        DB::table('users')->select(['id', 'email'])->orderBy('id')->chunkById(100, function ($users): void {
            foreach ($users as $user) {
                $username = Str::limit(Str::slug(Str::before($user->email, '@')), 40, '').'-'.$user->id;

                DB::table('users')->where('id', $user->id)->update(['username' => $username]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'role', 'kelompok', 'status']);
        });
    }
};
