<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apps manager: switches staff set in Caval OS for the Cavalcare and CavalPro
 * apps, and which Paystack mode each app payment was taken in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->json('value');
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->string('mode', 8)->default('live')->after('status');
        });
        Schema::table('care_bookings', function (Blueprint $t) {
            $t->boolean('is_test')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('care_bookings', fn (Blueprint $t) => $t->dropColumn('is_test'));
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('mode'));
        Schema::dropIfExists('app_settings');
    }
};
