<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('load_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name')->comment('User-friendly name for this saved comparison');
            $table->string('grade_file_name')->nullable();
            $table->string('plan_file_name')->nullable();
            $table->string('selected_programme')->nullable();
            $table->longText('compare_results')->comment('Full comparison result JSON');
            $table->longText('grade_preview')->nullable()->comment('Grade preview JSON');
            $table->json('intake_overrides')->nullable()->comment('Manual suggested intake overrides');
            $table->timestamps();

            $table->index('user_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('load_histories');
    }
};