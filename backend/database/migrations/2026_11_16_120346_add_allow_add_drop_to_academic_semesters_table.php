<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_semesters', function (Blueprint $table) {
            if (!Schema::hasColumn('academic_semesters', 'allow_add_drop')) {
                $table->boolean('allow_add_drop')->default(true)->after('label');
            }
        });
    }

    public function down(): void
    {
        Schema::table('academic_semesters', function (Blueprint $table) {
            $table->dropColumn('allow_add_drop');
        });
    }
};
