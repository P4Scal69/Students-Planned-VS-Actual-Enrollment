<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_semesters', function (Blueprint $table) {
            if (Schema::hasColumn('academic_semesters', 'is_current')) {
                $table->dropColumn('is_current');
            }
        });
    }

    public function down(): void
    {
        Schema::table('academic_semesters', function (Blueprint $table) {
            $table->boolean('is_current')->default(false)->after('label');
        });
    }
};
