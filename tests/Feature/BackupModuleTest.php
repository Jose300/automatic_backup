<?php

namespace Tests\Feature;

use App\Mail\DatabaseBackupMail;
use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Models\DriveAccount;
use App\Models\User;
use App\Services\Backups\BackupRunnerService;
use App\Services\Backups\GoogleDriveService;
use App\Services\Backups\SshDatabaseService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class BackupModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::where('email', 'jose.perera74@gmail.com')->firstOrFail();
    }

    public function test_backups_index_page_renders_for_authorized_user(): void
    {
        $response = $this->actingAs($this->admin)->get(route('respaldos.index'));

        $response->assertOk();
        $response->assertSee('Administración de Respaldos de Bases de Datos');
        $response->assertSee('Proyectos y Respaldos');
        $response->assertSee('Programación Automática');

        // Separate dedicated Google Drive accounts section + dynamic JSON listing endpoint
        $driveResponse = $this->actingAs($this->admin)->get(route('drive.index'));
        $driveResponse->assertOk();
        $driveResponse->assertSee('Cuentas de Google Drive');
        $driveResponse->assertSee('AGREGAR CUENTA DRIVE');

        $dataResponse = $this->actingAs($this->admin)->getJson(route('drive.data', ['status' => 'all', 'per_page' => 10]));
        $dataResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['stats' => ['total', 'active', 'pending_or_error', 'linked_projects'], 'data', 'meta']);
    }

    public function test_can_create_edit_and_delete_drive_account_with_encrypted_secrets(): void
    {
        $storeResp = $this->actingAs($this->admin)->postJson(route('respaldos.drive.store'), [
            'name' => 'Drive Respaldos Principal',
            'client_id' => '123456789-test.apps.googleusercontent.com',
            'client_secret' => 'GOCSPX-secret-value-123',
            'default_folder_id' => '1FolderIdExampleXYZ',
            'default_folder_name' => 'Backups Produccion',
        ]);

        $storeResp->assertOk()->assertJsonPath('success', true);

        $account = DriveAccount::firstOrFail();
        $this->assertSame('Drive Respaldos Principal', $account->name);
        $this->assertSame('123456789-test.apps.googleusercontent.com', $account->client_id);
        $this->assertSame('GOCSPX-secret-value-123', $account->client_secret);

        // Verify stored encrypted in DB (raw column value differs from plaintext)
        $rawRow = \DB::table('drive_accounts')->where('id', $account->id)->first();
        $this->assertNotEquals('GOCSPX-secret-value-123', $rawRow->client_secret);

        // Verify edit endpoint does not leak raw secrets
        $editResp = $this->actingAs($this->admin)->getJson(route('respaldos.drive.edit', $account));
        $editResp->assertOk()
            ->assertJsonMissing(['GOCSPX-secret-value-123'])
            ->assertJsonPath('account.has_client_secret', true);

        // Delete
        $delResp = $this->actingAs($this->admin)->deleteJson(route('respaldos.drive.destroy', $account));
        $delResp->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('drive_accounts', ['id' => $account->id]);
    }

    public function test_can_create_update_toggle_schedule_and_delete_backup_project(): void
    {
        $drive = DriveAccount::create([
            'name' => 'Drive Proyecto',
            'client_id' => 'cid-test',
            'client_secret' => 'csec-test',
            'refresh_token' => 'rtok-test',
            'status' => 'activo',
        ]);

        $storeResp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.store'), [
            'name' => 'Proyecto MariaDB SSH',
            'description' => 'Servidor CloudPanel',
            'db_engine' => 'mariadb',
            'ssh_host' => '203.0.113.10',
            'ssh_port' => 37941,
            'ssh_username' => 'root',
            'ssh_auth_type' => 'password',
            'ssh_password' => 'Pass!With[Special*Chars#',
            'ssh_timeout' => 15,
            'db_host' => '127.0.0.1',
            'db_port' => 3306,
            'db_name' => 'db_produccion',
            'db_username' => 'db_user',
            'db_password' => 'DbPass![87M',
            'compress_gzip' => true,
            'drive_account_id' => $drive->id,
            'drive_folder_id' => 'folder_123',
            'drive_folder_name' => 'Respaldos JJ',
            'keep_local_copy' => false,
            'retention_count' => 7,
            'schedule_enabled' => true,
            'schedule_frequency' => 'daily',
            'schedule_time' => '03:30',
            'timezone' => 'America/Caracas',
            'is_active' => true,
        ]);

        $storeResp->assertOk()->assertJsonPath('success', true);

        $project = BackupProject::firstOrFail();
        $this->assertSame('Proyecto MariaDB SSH', $project->name);
        $this->assertSame(37941, $project->ssh_port);
        $this->assertSame('30 3 * * *', $project->toCronExpression());
        $this->assertNotNull($project->next_run_at);

        // Verify password preserved on update when omitted
        $updateResp = $this->actingAs($this->admin)->putJson(route('respaldos.proyectos.update', $project), [
            'name' => 'Proyecto MariaDB SSH Actualizado',
            'db_engine' => 'mariadb',
            'ssh_host' => '203.0.113.10',
            'ssh_port' => 37941,
            'ssh_username' => 'root',
            'ssh_auth_type' => 'password',
            'ssh_password' => '',
            'db_host' => '127.0.0.1',
            'db_port' => 3306,
            'db_name' => 'db_produccion',
            'db_username' => 'db_user',
            'db_password' => '',
            'drive_account_id' => $drive->id,
            'schedule_enabled' => true,
            'schedule_frequency' => 'weekly',
            'schedule_time' => '04:15',
            'schedule_day_of_week' => 1,
            'timezone' => 'America/Caracas',
            'is_active' => true,
        ]);

        $updateResp->assertOk()->assertJsonPath('success', true);
        $project->refresh();
        $this->assertSame('Pass!With[Special*Chars#', $project->ssh_password);
        $this->assertSame('DbPass![87M', $project->db_password);
        $this->assertSame('15 4 * * 1', $project->toCronExpression());

        // Toggle schedule off
        $toggleResp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.toggle-schedule', $project));
        $toggleResp->assertOk()->assertJsonPath('schedule_enabled', false);
        $project->refresh();
        $this->assertFalse($project->schedule_enabled);
        $this->assertNull($project->next_run_at);

        // Delete
        $this->actingAs($this->admin)->deleteJson(route('respaldos.proyectos.destroy', $project))->assertOk();
        $this->assertDatabaseMissing('backup_projects', ['id' => $project->id]);
    }

    public function test_connection_test_endpoint_returns_structured_diagnostics_and_persists_status(): void
    {
        $project = BackupProject::create([
            'name' => 'Test Diag Project',
            'db_engine' => 'mariadb',
            'ssh_host' => '203.0.113.50',
            'ssh_port' => 2222,
            'ssh_username' => 'root',
            'ssh_auth_type' => 'password',
            'ssh_password' => 'secret',
            'db_host' => '127.0.0.1',
            'db_port' => 3306,
            'db_name' => 'app_db',
            'db_username' => 'app_user',
            'db_password' => 'db_secret',
        ]);

        $mockSsh = Mockery::mock(SshDatabaseService::class);
        $mockSsh->shouldReceive('testConnection')->once()->andReturn([
            'success' => false,
            'summary' => 'Acceso denegado para el usuario de base de datos «app_user».',
            'steps' => [
                ['step' => 1, 'title' => 'Conectividad TCP al servidor SSH', 'status' => 'ok', 'message' => 'OK', 'details' => null, 'suggestion' => null],
                ['step' => 4, 'title' => 'Conexión a la base de datos remota', 'status' => 'error', 'message' => 'Access denied', 'details' => 'ERROR 1045', 'suggestion' => 'Verifique credenciales'],
            ],
            'meta' => [],
            'checked_at' => now()->format('d/m/Y h:i:s A'),
        ]);
        $this->app->instance(SshDatabaseService::class, $mockSsh);

        $resp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.test', $project));
        $resp->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('steps.1.details', 'ERROR 1045');

        $project->refresh();
        $this->assertSame('error', $project->last_connection_status);
        $this->assertNotNull($project->last_connection_checked_at);
    }

    public function test_manual_and_scheduled_backup_execution_uploads_to_google_drive(): void
    {
        $drive = DriveAccount::create([
            'name' => 'Drive Test',
            'google_email' => 'backup@example.com',
            'client_id' => 'cid',
            'client_secret' => 'csec',
            'refresh_token' => 'rtok',
            'access_token' => 'valid-token',
            'token_expires_at' => now()->addHour(),
            'default_folder_id' => '1AbCdEfGhIjKlMnOpQrStUvWxYz12',
            'status' => 'activo',
        ]);

        $project = BackupProject::create([
            'name' => 'ERP Produccion',
            'db_engine' => 'mariadb',
            'ssh_host' => '203.0.113.20',
            'ssh_port' => 37941,
            'ssh_username' => 'root',
            'ssh_auth_type' => 'password',
            'ssh_password' => 'sshpass',
            'db_host' => '127.0.0.1',
            'db_port' => 3306,
            'db_name' => 'erp_db',
            'db_username' => 'erp_user',
            'db_password' => 'dbpass',
            'drive_account_id' => $drive->id,
            'drive_folder_id' => '1AbCdEfGhIjKlMnOpQrStUvWxYz12',
            'schedule_enabled' => true,
            'schedule_frequency' => 'daily',
            'schedule_time' => '02:00',
            'next_run_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        // Fake SshDatabaseService creating a real temporary dump file
        $mockSsh = Mockery::mock(SshDatabaseService::class);
        $mockSsh->shouldReceive('createDumpAndDownload')->twice()->andReturnUsing(function ($proj, $localDir, $log) {
            if (!is_dir($localDir)) {
                mkdir($localDir, 0755, true);
            }
            $fileName = 'erp_produccion_erp_db_test.sql.gz';
            $path = $localDir . DIRECTORY_SEPARATOR . $fileName;
            file_put_contents($path, gzencode('-- SQL DUMP CONTENT --'));
            $log('Volcado simulado completado.');

            return [
                'file_path' => $path,
                'file_name' => $fileName,
                'size_bytes' => filesize($path),
                'compressed' => true,
            ];
        });
        $this->app->instance(SshDatabaseService::class, $mockSsh);

        // Fake Google Drive resumable upload endpoints
        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(
                '',
                200,
                ['Location' => 'https://www.googleapis.com/upload/drive/v3/resumable-session-123']
            ),
            'https://www.googleapis.com/upload/drive/v3/resumable-session-123' => Http::response([
                'id' => 'gdrive_file_999',
                'name' => 'erp_produccion_erp_db_test.sql.gz',
                'webViewLink' => 'https://drive.google.com/file/d/gdrive_file_999/view',
                'size' => 42,
            ], 200),
        ]);

        // 1. Manual run via HTTP
        $resp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.run', $project));
        $resp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('execution.drive_web_view_link', 'https://drive.google.com/file/d/gdrive_file_999/view');

        $this->assertDatabaseHas('backup_executions', [
            'backup_project_id' => $project->id,
            'trigger_type' => 'manual',
            'status' => 'success',
            'drive_file_id' => 'gdrive_file_999',
        ]);

        // 2. Scheduled run via Artisan command
        $project->refresh();
        $project->updateQuietly(['next_run_at' => now()->subMinutes(5)]);
        $this->artisan('backups:run-scheduled')->assertExitCode(0);

        $this->assertDatabaseHas('backup_executions', [
            'backup_project_id' => $project->id,
            'trigger_type' => 'scheduled',
            'status' => 'success',
            'drive_file_id' => 'gdrive_file_999',
        ]);
    }

    public function test_posix_quote_safely_escapes_special_characters_in_passwords(): void
    {
        $service = new SshDatabaseService();
        $quoted = $service->posixQuote("L17DSxO![87M's*#\$");
        $this->assertSame("'L17DSxO![87M'\\''s*#\$'", $quoted);
    }

    public function test_google_drive_service_resolves_folder_paths_and_urls(): void
    {
        $service = new GoogleDriveService();

        // Extract ID from full Drive URL
        $this->assertSame(
            '1AbCdEfGhIjKlMnOpQrStUvWxYz',
            $service->extractFolderIdFromUrl('https://drive.google.com/drive/u/0/folders/1AbCdEfGhIjKlMnOpQrStUvWxYz?usp=sharing')
        );

        // Parse human-readable folder paths (both slash and breadcrumb format)
        $this->assertSame(
            ['BackupsServidor', 'inversiones_kombi'],
            $service->parseFolderPathSegments('BackupsServidor/inversiones_kombi')
        );
        $this->assertSame(
            ['BackupsServidor', 'inversiones_kombi'],
            $service->parseFolderPathSegments('Mi unidad > BackupsServidor > inversiones_kombi')
        );
        // Raw Drive folder IDs return null so they are verified directly as IDs
        $this->assertNull($service->parseFolderPathSegments('1AbCdEfGhIjKlMnOpQrStUvWxYz'));

        // End-to-end testConnection resolving "BackupsServidor/inversiones_kombi"
        $account = DriveAccount::create([
            'name' => 'Drive Mi Unidad',
            'client_id' => 'cid',
            'client_secret' => 'csec',
            'refresh_token' => 'rtok',
            'status' => 'activo',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fresh-access-token',
                'expires_in' => 3600,
            ], 200),
            'https://www.googleapis.com/drive/v3/about*' => Http::response([
                'user' => ['emailAddress' => 'jose@example.com'],
                'storageQuota' => ['usage' => 1048576, 'limit' => 16106127360],
            ], 200),
            'https://www.googleapis.com/drive/v3/files*' => function ($request) {
                $q = (string) ($request->data()['q'] ?? '');
                if (str_contains($q, 'BackupsServidor')) {
                    return Http::response(['files' => [['id' => 'id_backups_servidor', 'name' => 'BackupsServidor']]], 200);
                }
                if (str_contains($q, 'inversiones_kombi') && str_contains($q, 'id_backups_servidor')) {
                    return Http::response(['files' => [['id' => 'id_inversiones_kombi', 'name' => 'inversiones_kombi']]], 200);
                }
                return Http::response(['files' => []], 200);
            },
        ]);

        $res = $service->testConnection($account, 'BackupsServidor/inversiones_kombi');
        $this->assertTrue($res['success']);
        $this->assertSame('id_inversiones_kombi', $res['meta']['folder_id']);
        $this->assertSame('BackupsServidor / inversiones_kombi', $res['meta']['folder_name']);
    }

    public function test_backup_can_be_delivered_by_email_only_without_drive_account(): void
    {
        Mail::fake();

        // Reject project with no delivery destination at all
        $invalidResp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.store'), [
            'name' => 'Sin Destino',
            'db_engine' => 'mariadb',
            'ssh_host' => '203.0.113.99',
            'ssh_port' => 22,
            'ssh_username' => 'root',
            'ssh_auth_type' => 'password',
            'ssh_password' => 'secret',
            'db_host' => '127.0.0.1',
            'db_port' => 3306,
            'db_name' => 'mi_bd',
            'db_username' => 'root',
            'drive_account_id' => null,
            'send_email' => false,
            'keep_local_copy' => false,
            'schedule_enabled' => false,
            'schedule_frequency' => 'daily',
            'schedule_time' => '02:00',
        ]);
        $invalidResp->assertStatus(422)->assertJsonValidationErrors(['drive_account_id']);

        // Create project with Email ONLY (no Drive account)
        $createResp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.store'), [
            'name' => 'Proyecto Solo Correo',
            'db_engine' => 'mariadb',
            'ssh_host' => '203.0.113.99',
            'ssh_port' => 22,
            'ssh_username' => 'root',
            'ssh_auth_type' => 'password',
            'ssh_password' => 'secret',
            'db_host' => '127.0.0.1',
            'db_port' => 3306,
            'db_name' => 'mi_bd',
            'db_username' => 'root',
            'drive_account_id' => null,
            'send_email' => true,
            'email_recipients' => 'destino1@example.com, destino2@example.com',
            'keep_local_copy' => false,
            'schedule_enabled' => false,
            'schedule_frequency' => 'daily',
            'schedule_time' => '02:00',
        ]);
        $createResp->assertOk()->assertJsonPath('success', true);

        $project = BackupProject::where('name', 'Proyecto Solo Correo')->firstOrFail();
        $this->assertNull($project->drive_account_id);
        $this->assertTrue($project->send_email);

        $mockSsh = Mockery::mock(SshDatabaseService::class);
        $mockSsh->shouldReceive('createDumpAndDownload')->once()->andReturnUsing(function ($proj, $localDir, $log) {
            if (!is_dir($localDir)) {
                mkdir($localDir, 0755, true);
            }
            $fileName = 'proyecto_solo_correo_mi_bd.sql.gz';
            $path = $localDir . DIRECTORY_SEPARATOR . $fileName;
            file_put_contents($path, gzencode('-- SQL BACKUP FOR EMAIL --'));
            $log('Volcado completado.');

            return [
                'file_path' => $path,
                'file_name' => $fileName,
                'size_bytes' => filesize($path),
                'compressed' => true,
            ];
        });
        $this->app->instance(SshDatabaseService::class, $mockSsh);

        $runResp = $this->actingAs($this->admin)->postJson(route('respaldos.proyectos.run', $project));
        $runResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('execution.email_sent', true);

        Mail::assertSent(DatabaseBackupMail::class, function (DatabaseBackupMail $mail) {
            return $mail->hasTo('destino1@example.com')
                && $mail->hasTo('destino2@example.com')
                && !$mail->attachmentSkippedForSize;
        });

        $this->assertDatabaseHas('backup_executions', [
            'backup_project_id' => $project->id,
            'status' => 'success',
            'drive_file_id' => null,
            'email_sent' => true,
        ]);
    }
}
