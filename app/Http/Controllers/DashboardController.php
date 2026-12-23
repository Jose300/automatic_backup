<?php

namespace App\Http\Controllers;

use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Models\DriveAccount;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = [
            'total_projects' => BackupProject::count(),
            'active_schedules' => BackupProject::where('is_active', true)->where('schedule_enabled', true)->count(),
            'drive_connected' => DriveAccount::where('status', 'activo')->count(),
            'backups_success_24h' => BackupExecution::where('status', 'success')->where('created_at', '>=', now()->subDay())->count(),
            'backups_failed_24h' => BackupExecution::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
        ];

        return view('dashboard', compact('stats'));
    }
}
