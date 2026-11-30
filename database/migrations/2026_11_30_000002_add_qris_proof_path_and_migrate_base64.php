<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('daily_reports_menu1')) {
            if (! Schema::hasColumn('daily_reports_menu1', 'qris_proof_path')) {
                Schema::table('daily_reports_menu1', function (Blueprint $table) {
                    $table->string('qris_proof_path', 255)->nullable()->after('qris_proof_base64');
                });
            }

            // Migrate existing base64 strings to private local storage files
            $reports = DB::table('daily_reports_menu1')
                ->whereNotNull('qris_proof_base64')
                ->where('qris_proof_base64', '!=', '')
                ->get();

            foreach ($reports as $r) {
                try {
                    $base64 = $r->qris_proof_base64;
                    if (preg_match('/^data:image\/(\w+);base64,/', $base64, $matches)) {
                        $extension = strtolower($matches[1]);
                        if ($extension === 'jpeg') {
                            $extension = 'jpg';
                        }
                        $cleanData = substr($base64, strpos($base64, ',') + 1);
                        $decoded = base64_decode($cleanData);
                        if ($decoded !== false) {
                            $filename = 'qris-proofs/'.$r->id.'_'.time().'.'.$extension;
                            Storage::disk('local')->put($filename, $decoded);

                            DB::table('daily_reports_menu1')->where('id', $r->id)->update([
                                'qris_proof_path' => $filename,
                                'qris_proof_base64' => null,
                            ]);
                        }
                    }
                } catch (Throwable $e) {
                    // Silently continue for safe migration
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('daily_reports_menu1') && Schema::hasColumn('daily_reports_menu1', 'qris_proof_path')) {
            Schema::table('daily_reports_menu1', function (Blueprint $table) {
                $table->dropColumn('qris_proof_path');
            });
        }
    }
};
