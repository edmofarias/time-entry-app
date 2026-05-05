<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('employee_id')->constrained();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('task_id')->constrained();
            $table->date('entry_date');
            $table->unsignedSmallInteger('minutes');
            $table->timestamps();

            $table->index(['employee_id', 'entry_date']);
            $table->index(['company_id', 'entry_date']);
            $table->index('project_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
    }
};
