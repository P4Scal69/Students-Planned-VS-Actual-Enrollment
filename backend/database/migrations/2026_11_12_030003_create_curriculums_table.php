<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_id')->constrained('programmes')->cascadeOnDelete();
            $table->string('code')->unique();
            $table->string('version');
            $table->string('effective_intake')->nullable();
            $table->unsignedTinyInteger('total_semesters')->default(0);
            $table->unsignedInteger('total_credit_hours')->default(0);
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['programme_id', 'version']);
            $table->index(['programme_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculums');
    }
};
