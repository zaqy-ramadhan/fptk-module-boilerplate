<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fptks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('requisition_number', 50)->nullable()->index();
            $table->date('request_date')->nullable();
            $table->string('status', 50)->default('draft')->index();

            // 1. Data Requester
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requester_name', 150)->nullable();
            $table->string('requester_npk', 50)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('department_name', 150)->nullable();
            $table->string('section_name', 150)->nullable();

            // 4. Detail Requisition
            $table->string('cost_center', 100)->nullable();
            $table->string('requisition_objectives', 100)->nullable();
            $table->string('replacement_reason', 150)->nullable();
            $table->foreignId('replaced_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('replaced_employee_name', 150)->nullable();
            $table->string('replaced_employee_npk', 50)->nullable();
            $table->foreignId('evaluation_id')->nullable()->constrained('employee_evaluations')->nullOnDelete();
            $table->boolean('apprenticeship_period')->default(false);
            $table->string('manpower_plan', 100)->nullable();

            // 2. Requirement
            $table->string('position', 150)->nullable();
            $table->string('fulfillment_type', 50)->nullable();
            $table->string('employment_status', 50)->nullable();
            $table->string('job_level', 50)->nullable();
            $table->string('duration', 100)->nullable();
            $table->integer('number_of_employee')->default(1);
            $table->date('fulfillment_date')->nullable();

            // 3. Man Specification & Job Specification
            $table->string('min_education', 50)->nullable();
            $table->string('min_experience', 50)->nullable();
            $table->json('technical_skills')->nullable();
            $table->json('soft_skills')->nullable();
            $table->text('job_description')->nullable();

            // 5. Acknowledge & Approvals
            $table->string('acknowledged_by', 150)->nullable();
            $table->json('approval_workflow')->nullable();
            $table->unsignedInteger('current_step')->default(1);
            $table->unsignedInteger('total_steps')->default(3);
            $table->text('reject_reason')->nullable();
            $table->timestamp('approved_spv_at')->nullable();
            $table->timestamp('approved_dept_head_at')->nullable();
            $table->timestamp('approved_hrd_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fptks');
    }
};
