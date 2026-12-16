<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_store_sections_returns_default_sections(): void
    {
        $this->getJson('/api/store/sections')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('data.0.type', 'top_bar')
            ->assertJsonPath('data.1.type', 'hero')
            ->assertJsonPath('data.5.type', 'about_inquiry')
            ->assertJsonPath('data.6.type', 'footer');
    }

    public function test_admin_can_reorder_hide_edit_and_add_custom_sections(): void
    {
        $this->actingAsUserWithPermissions([
            'governorates.view',
            'governorates.update',
        ]);

        $initial = $this->getJson('/api/store/settings/sections')
            ->assertOk()
            ->json('data');

        $initial[2]['is_visible'] = false; // Hide trust_pillars
        $initial[] = [
            'id' => 'custom_cta_1',
            'type' => 'custom_cta',
            'is_visible' => true,
            'data' => [
                'eyebrow' => 'عرض خاص',
                'title' => 'موسوعة النقض الكاملة',
                'description' => 'خصم خاص للمكاتب القانونية.',
                'button_text' => 'اطلب الآن',
                'button_href' => '#catalog',
            ],
        ];

        $this->putJson('/api/store/settings/sections', [
            'sections' => $initial,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(8, 'data');

        // Public endpoint excludes hidden trust_pillars and includes custom_cta
        $public = $this->getJson('/api/store/sections')
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->json('data');

        $types = array_column($public, 'type');
        $this->assertNotContains('trust_pillars', $types);
        $this->assertContains('custom_cta', $types);
        $this->assertContains('footer', $types);
    }

    public function test_admin_can_update_footer_section_content(): void
    {
        $this->actingAsUserWithPermissions([
            'governorates.view',
            'governorates.update',
        ]);

        $sections = $this->getJson('/api/store/settings/sections')
            ->assertOk()
            ->json('data');

        foreach ($sections as &$section) {
            if (($section['type'] ?? '') === 'footer') {
                $section['data']['headline'] = 'عنوان فوتر محدث';
                $section['data']['phone'] = '01099998888';
                $section['data']['highlights'] = ['نقطة أولى', 'نقطة ثانية'];
            }
        }
        unset($section);

        $this->putJson('/api/store/settings/sections', [
            'sections' => $sections,
        ])->assertOk();

        $public = $this->getJson('/api/store/sections')->assertOk()->json('data');
        $footer = collect($public)->firstWhere('type', 'footer');

        $this->assertNotNull($footer);
        $this->assertSame('عنوان فوتر محدث', $footer['data']['headline']);
        $this->assertSame('01099998888', $footer['data']['phone']);
        $this->assertSame(['نقطة أولى', 'نقطة ثانية'], $footer['data']['highlights']);
    }

    public function test_unauthorized_user_cannot_manage_sections(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/store/settings/sections')->assertForbidden();
        $this->putJson('/api/store/settings/sections', ['sections' => []])->assertForbidden();
    }
}
