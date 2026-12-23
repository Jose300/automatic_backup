<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_project_id')->constrained('backup_projects')->cascadeOnDelete();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('trigger_type', ['manual', 'scheduled'])->default('manual');
            $table->enum('status', ['pending', 'running', 'success', 'failed'])->default('pending');
            $table->string('file_name', 255)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->string('local_path', 500)->nullable();
            $table->foreignId('drive_account_id')->nullable()->constrained('drive_accounts')->nullOnDelete();
            $table->string('drive_folder_id', 255)->nullable();
            $table->string('drive_file_id', 255)->nullable();
            $table->string('drive_web_view_link', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->longText('output_log')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['backup_project_id', 'created_at'], 'idx_backup_exec_project_date');
            $table->index(['status', 'created_at'], 'idx_backup_exec_status_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_executions');
    }
};
