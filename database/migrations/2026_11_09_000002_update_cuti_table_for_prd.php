<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cuti MODIFY `type` VARCHAR(20) NOT NULL DEFAULT 'tahunan'");
        } else {
            // Driver lain (sqlite/pgsql): enum = CHECK constraint, jadi kolom dibangun ulang.
            Schema::table('cuti', fn (Blueprint $table) => $table->string('type_new', 20)->default('tahunan'));
            DB::table('cuti')->update(['type_new' => DB::raw('type')]);
            Schema::table('cuti', fn (Blueprint $table) => $table->dropColumn('type'));
            Schema::table('cuti', fn (Blueprint $table) => $table->renameColumn('type_new', 'type'));
        }
        DB::table('cuti')->where('type', 'cuti')->update(['type' => 'tahunan']);

        Schema::table('cuti', function (Blueprint $table) {
            if (!Schema::hasColumn('cuti', 'judul')) {                            // CUT-01 (mungkin sudah ada)
                $table->string('judul')->nullable();
            }
            $table->unsignedSmallInteger('days')->default(0);                    // hari kerja yang dipakai
            $table->unsignedSmallInteger('days_deducted')->default(0);           // idempotensi potong saldo (CUT-10)
            $table->string('attachment_path')->nullable();                       // CUT-13 surat dokter/RS
            // CUT-05: approval berjenjang atasan -> HR
            $table->string('approval_stage', 10)->default('head');               // head | hr | done
            $table->unsignedBigInteger('head_approved_by')->nullable();
            $table->timestamp('head_approved_at')->nullable();
            $table->text('head_notes')->nullable();

            $table->foreign('head_approved_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['status', 'approval_stage']);
        });

        // Data lama dianggap sudah final.
        DB::table('cuti')->whereIn('status', ['approved', 'rejected'])->update(['approval_stage' => 'done']);
    }

    public function down(): void
    {
        Schema::table('cuti', function (Blueprint $table) {
            $table->dropForeign(['head_approved_by']);
            $table->dropIndex(['status', 'approval_stage']);
            $table->dropColumn([
                'judul', 'days', 'days_deducted', 'attachment_path',
                'approval_stage', 'head_approved_by', 'head_approved_at', 'head_notes',
            ]);
        });

        // Lossy: 'melahirkan' tidak ada di enum lama dan dipetakan ke 'izin'.
        DB::table('cuti')->where('type', 'tahunan')->update(['type' => 'cuti']);
        DB::table('cuti')->where('type', 'melahirkan')->update(['type' => 'izin']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE cuti MODIFY `type` ENUM('cuti','sakit','izin') NOT NULL DEFAULT 'cuti'");
        }
    }
};
