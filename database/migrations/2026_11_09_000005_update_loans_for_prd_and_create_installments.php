<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->string('title')->nullable()->after('user_id');   // PIN-01 judul
            $table->text('reason')->nullable()->after('title');      // PIN-01 alasan peminjaman
            $table->timestamp('settled_at')->nullable();             // lunas
        });

        // PIN-08: jadwal cicilan dicatat manual oleh Finance
        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['loan_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_installments');
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn(['title', 'reason', 'settled_at']);
        });
    }
};
