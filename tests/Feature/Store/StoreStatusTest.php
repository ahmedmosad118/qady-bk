<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_store_status_defaults_to_live(): void
    {
        $this->getJson('/api/store/status')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mode', 'live')
            ->assertJsonPath('data.message', '');
    }

    public function test_admin_can_update_store_status_modes_and_messages(): void
    {
        $this->actingAsUserWithPermissions([
            'governorates.view',
            'governorates.update',
        ]);

        $this->putJson('/api/store/settings/status', [
            'mode' => 'coming_soon',
            'coming_soon_message' => 'نفتتح قريبًا بإصدارات قانونية جديدة.',
            'maintenance_message' => 'المتجر تحت الصيانة حاليًا.',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.mode', 'coming_soon')
            ->assertJsonPath('data.coming_soon_message', 'نفتتح قريبًا بإصدارات قانونية جديدة.')
            ->assertJsonPath('data.maintenance_message', 'المتجر تحت الصيانة حاليًا.');

        $this->getJson('/api/store/status')
            ->assertOk()
            ->assertJsonPath('data.mode', 'coming_soon')
            ->assertJsonPath('data.message', 'نفتتح قريبًا بإصدارات قانونية جديدة.');

        $this->putJson('/api/store/settings/status', [
            'mode' => 'maintenance',
            'coming_soon_message' => 'نفتتح قريبًا بإصدارات قانونية جديدة.',
            'maintenance_message' => 'المتجر تحت الصيانة حاليًا.',
        ])->assertOk();

        $this->getJson('/api/store/status')
            ->assertOk()
            ->assertJsonPath('data.mode', 'maintenance')
            ->assertJsonPath('data.message', 'المتجر تحت الصيانة حاليًا.');
    }

    public function test_unauthorized_user_cannot_view_or_update_store_status_settings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/store/settings/status')->assertForbidden();

        $this->putJson('/api/store/settings/status', [
            'mode' => 'maintenance',
            'maintenance_message' => 'Blocked',
        ])->assertForbidden();
    }

    public function test_invalid_store_status_mode_is_rejected(): void
    {
        $this->actingAsUserWithPermissions(['governorates.update']);

        $this->putJson('/api/store/settings/status', [
            'mode' => 'invalid_mode',
        ])->assertUnprocessable();
    }
}
