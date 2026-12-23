<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_projects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->enum('db_engine', ['mariadb', 'mysql', 'postgresql'])->default('mariadb');

            // Conexión SSH
            $table->string('ssh_host', 255);
            $table->unsignedSmallInteger('ssh_port')->default(22);
            $table->string('ssh_username', 120);
            $table->enum('ssh_auth_type', ['password', 'private_key'])->default('password');
            $table->text('ssh_password')->nullable();
            $table->longText('ssh_private_key')->nullable();
            $table->text('ssh_passphrase')->nullable();
            $table->unsignedSmallInteger('ssh_timeout')->default(15);

            // Conexión Base de Datos (desde el servidor remoto)
            $table->string('db_host', 255)->default('127.0.0.1');
            $table->unsignedSmallInteger('db_port')->default(3306);
            $table->string('db_name', 150);
            $table->string('db_username', 120);
            $table->text('db_password')->nullable();
            $table->boolean('compress_gzip')->default(true);

            // Almacenamiento Google Drive y retención
            $table->foreignId('drive_account_id')->nullable()->constrained('drive_accounts')->nullOnDelete();
            $table->string('drive_folder_id', 255)->nullable();
            $table->string('drive_folder_name', 255)->nullable();
            $table->boolean('keep_local_copy')->default(false);
            $table->unsignedSmallInteger('retention_count')->default(7);

            // Programación automática (tareas programadas)
            $table->boolean('schedule_enabled')->default(false);
            $table->enum('schedule_frequency', ['daily', 'weekly', 'monthly', 'custom_cron'])->default('daily');
            $table->string('schedule_time', 5)->default('02:00');
            $table->unsignedTinyInteger('schedule_day_of_week')->nullable();
            $table->unsignedTinyInteger('schedule_day_of_month')->nullable();
            $table->string('schedule_cron', 100)->nullable();
            $table->string('timezone', 64)->default('America/Caracas');
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->enum('last_run_status', ['success', 'failed', 'running'])->nullable();

            // Diagnóstico de conexión y estado general
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_connection_checked_at')->nullable();
            $table->enum('last_connection_status', ['ok', 'error'])->nullable();
            $table->text('last_connection_message')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'schedule_enabled', 'next_run_at'], 'idx_backup_projects_schedule');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_projects');
    }
};
