<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $t) {
            $t->string('agency_name', 120)->nullable()->after('employment');
        });
        Schema::table('patients', function (Blueprint $t) {
            $t->string('photo_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $t) => $t->dropColumn('photo_path'));
        Schema::table('professionals', fn (Blueprint $t) => $t->dropColumn('agency_name'));
    }
};
