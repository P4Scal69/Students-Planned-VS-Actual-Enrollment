<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('project_title');
            $table->string('supervisor_preference_1')->nullable();
            $table->string('supervisor_preference_2')->nullable();
            $table->string('supervisor_preference_3')->nullable();
            $table->string('status', 30)->default('submitted');
            $table->text('admin_notes')->nullable();
            $table->timestamps();
            $table->unique('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_submissions');
    }
};
