<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SistemaAlertaNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::where('email', 'jose.perera74@gmail.com')->firstOrFail();
    }

    public function test_notification_center_bell_api_detail_read_and_delete_flow(): void
    {
        // 1. Trigger a test notification
        $this->actingAs($this->admin)
            ->postJson(route('notificaciones.simulate'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 1);

        // 2. Notification center renders properly
        $this->actingAs($this->admin)
            ->get(route('notificaciones.index'))
            ->assertOk()
            ->assertSee('Centro de Notificaciones')
            ->assertSee('Alerta de Prueba del Sistema');

        // 3. Header bell recent API returns unread alert
        $recentResp = $this->actingAs($this->admin)->getJson(route('notificaciones.recent'));
        $recentResp->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'notifications');

        $notifId = $recentResp->json('notifications.0.id');

        // 4. Opening detail marks it as read and returns full payload
        $this->actingAs($this->admin)
            ->getJson(route('notificaciones.detalle', $notifId))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('notificacion.titulo', 'Alerta de Prueba del Sistema');

        // 5. Add a second notification and test mark-all-read
        $this->admin->notify(new SistemaAlertaNotification(
            titulo: 'Respaldo Completado: Proyecto Test',
            mensaje: 'Respaldo completado correctamente.',
            grupoClave: 'respaldo_exitoso',
            grupoNombre: 'Respaldos Exitosos',
        ));

        $this->actingAs($this->admin)
            ->postJson(route('notificaciones.mark-all-read'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // 6. Delete individual notification
        $this->actingAs($this->admin)
            ->deleteJson(route('notificaciones.destroy', $notifId))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_count', 1);

        // 7. Clear all notifications
        $this->actingAs($this->admin)
            ->postJson(route('notificaciones.clear-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $this->admin->notifications()->count());
    }
}
