<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('student_code')->unique();
            $table->string('full_name');
            $table->string('email')->nullable();
            $table->string('contact_number')->nullable();
            $table->foreignId('programme_id')->constrained('programmes')->restrictOnDelete();
            $table->string('intake')->nullable();
            $table->foreignId('curriculum_id')->constrained('curriculums')->restrictOnDelete();
            $table->unsignedTinyInteger('current_semester')->default(1);
            $table->string('academic_status')->default('active');
            $table->date('admission_date')->nullable();
            $table->timestamps();

            $table->index(['programme_id', 'intake', 'academic_status']);
            $table->index('curriculum_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
