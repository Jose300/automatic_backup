<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_projects', function (Blueprint $table) {
            $table->boolean('send_email')->default(false)->after('drive_folder_name');
            $table->string('email_recipients', 500)->nullable()->after('send_email');
        });

        Schema::table('backup_executions', function (Blueprint $table) {
            $table->boolean('email_sent')->default(false)->after('drive_web_view_link');
            $table->string('email_recipients', 500)->nullable()->after('email_sent');
            $table->text('email_error')->nullable()->after('email_recipients');
        });
    }

    public function down(): void
    {
        Schema::table('backup_executions', function (Blueprint $table) {
            $table->dropColumn(['email_sent', 'email_recipients', 'email_error']);
        });

        Schema::table('backup_projects', function (Blueprint $table) {
            $table->dropColumn(['send_email', 'email_recipients']);
        });
    }
};
