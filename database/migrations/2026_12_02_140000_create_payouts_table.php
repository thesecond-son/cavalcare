<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Caregiver payouts recorded by Finance in Caval OS (manual bank transfer for now). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('professional_id')->constrained('professionals');
            $t->unsignedBigInteger('amount_kobo');
            $t->unsignedInteger('visits_count');
            $t->string('method', 20)->default('bank_transfer');
            $t->string('reference', 120);
            $t->string('note', 255)->nullable();
            $t->timestamp('paid_at');
            $t->foreignId('recorded_by')->constrained('users');
            $t->timestamps();
            $t->index(['professional_id', 'paid_at']);
        });

        Schema::table('visits', function (Blueprint $t) {
            $t->foreignUuid('payout_id')->nullable()->after('pay_state')->constrained('payouts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('payout_id');
        });
        Schema::dropIfExists('payouts');
    }
};
