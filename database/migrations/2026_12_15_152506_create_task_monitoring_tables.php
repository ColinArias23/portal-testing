<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_sprints', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('goal', 500)->nullable();
            $table->string('state', 10)->default('future');
            $table->dateTime('start_at')->nullable();
            $table->dateTime('end_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('closed_reason', 10)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['state', 'end_at']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('type', 10)->default('Task');
            $table->string('status', 20)->default('Pending');
            $table->string('priority', 10)->default('Medium');
            $table->unsignedSmallInteger('points')->default(0);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedSmallInteger('estimated_hours')->default(0);
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('sprint_id')->nullable()->constrained('task_sprints')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['sprint_id', 'status']);
            $table->index('assigned_to');
            $table->index('due_date');
        });

        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index('task_id');
        });

        Schema::create('task_subtasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('title', 200);
            $table->boolean('is_done')->default(false);
            $table->timestamps();

            $table->index('task_id');
        });

        Schema::create('task_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description', 500);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['task_id', 'created_at']);
        });

        Schema::create('task_sprint_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('sprint_id')->nullable()->constrained('task_sprints')->nullOnDelete();
            $table->string('sprint_name', 80);
            $table->dateTime('sprint_start_at')->nullable();
            $table->dateTime('sprint_end_at')->nullable();
            $table->string('status_at_close', 20);
            $table->unsignedTinyInteger('progress_at_close')->default(0);
            $table->string('moved_to', 80);
            $table->string('closed_reason', 10);
            $table->dateTime('closed_at');
            $table->timestamps();

            $table->unique(['task_id', 'sprint_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_sprint_histories');
        Schema::dropIfExists('task_activities');
        Schema::dropIfExists('task_subtasks');
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('task_sprints');
    }
};
