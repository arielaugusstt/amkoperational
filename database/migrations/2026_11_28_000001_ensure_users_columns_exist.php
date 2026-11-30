<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'id_spg')) {
                    $table->string('id_spg', 50)->nullable()->unique()->after('id');
                }
                if (! Schema::hasColumn('users', 'username')) {
                    $table->string('username', 100)->nullable()->unique()->after('name');
                }
                if (! Schema::hasColumn('users', 'pin_plain')) {
                    $table->string('pin_plain', 50)->nullable()->after('email');
                }
                if (! Schema::hasColumn('users', 'role')) {
                    $table->string('role', 50)->default('spg')->after('password');
                }
                if (! Schema::hasColumn('users', 'status_aktif')) {
                    $table->boolean('status_aktif')->default(true)->after('role');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Safe down: do not drop user data in production
    }
};
