<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_semesters', function (Blueprint $table) {
            $table->id();
            $table->string('academic_session');
            $table->unsignedTinyInteger('semester_no');
            $table->string('label')->nullable();
            $table->boolean('allow_add_drop')->default(true);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();

            $table->unique(['academic_session', 'semester_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_semesters');
    }
};
