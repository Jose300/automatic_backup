<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('google_email', 255)->nullable();
            $table->text('client_id');
            $table->text('client_secret');
            $table->text('refresh_token')->nullable();
            $table->text('access_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('default_folder_id', 255)->nullable();
            $table->string('default_folder_name', 255)->nullable();
            $table->enum('status', ['pendiente', 'activo', 'inactivo', 'error'])->default('pendiente');
            $table->timestamp('last_tested_at')->nullable();
            $table->enum('last_test_status', ['ok', 'error'])->nullable();
            $table->text('last_test_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_accounts');
    }
};
