<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A credential can hold more than one document (references: up to two
 * letters). "files" lists them; file_path stays as the first one so older
 * code and screens keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credentials', function (Blueprint $t) {
            $t->json('files')->nullable()->after('file_path');
        });

        // Bring existing single documents into the list.
        DB::table('credentials')->whereNotNull('file_path')->orderBy('id')->each(function ($c) {
            DB::table('credentials')->where('id', $c->id)->update([
                'files' => json_encode([['path' => $c->file_path, 'name' => basename($c->file_path), 'uploaded_at' => $c->updated_at]]),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('credentials', fn (Blueprint $t) => $t->dropColumn('files'));
    }
};
