<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'pin_plain')) {
            // (a) Ensure all existing users have hashed password from pin_plain if password is empty or not hashed
            $users = DB::table('users')->whereNotNull('pin_plain')->where('pin_plain', '!=', '')->get();
            foreach ($users as $u) {
                if (empty($u->password) || ! Hash::check($u->pin_plain, $u->password)) {
                    DB::table('users')->where('id', $u->id)->update([
                        'password' => Hash::make($u->pin_plain),
                    ]);
                }
            }

            // (b) Drop column pin_plain
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('pin_plain');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'pin_plain')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('pin_plain', 50)->nullable();
            });
        }
    }
};
