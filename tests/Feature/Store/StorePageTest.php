<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\Store\StorePageSlug;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_store_pages_returns_all_default_pages_contact_and_egp_note(): void
    {
        $response = $this->getJson('/api/store/pages')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(5, 'data.pages')
            ->assertJsonStructure([
                'success',
                'data' => [
                    'pricing_currency_note',
                    'contact' => ['email', 'phone', 'whatsapp', 'address', 'working_hours', 'map_url'],
                    'pages' => [
                        '*' => ['slug', 'title', 'subtitle', 'content', 'is_published', 'updated_at'],
                    ],
                ],
            ]);

        $slugs = array_column($response->json('data.pages'), 'slug');
        $this->assertSame(StorePageSlug::values(), $slugs);
        $this->assertStringContainsString('EGP', (string) $response->json('data.pricing_currency_note'));
    }

    public function test_public_single_page_returns_page_details_and_404_for_unknown_slug(): void
    {
        $this->getJson('/api/store/pages/refund-policy')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'refund-policy')
            ->assertJsonStructure([
                'data' => ['slug', 'title', 'subtitle', 'content', 'pricing_currency_note', 'contact'],
            ]);

        $this->getJson('/api/store/pages/non-existent-page')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_admin_can_update_pages_contact_details_and_publish_state(): void
    {
        $this->actingAsUserWithPermissions([
            'governorates.view',
            'governorates.update',
        ]);

        $initial = $this->getJson('/api/store/settings/pages')
            ->assertOk()
            ->json('data');

        $pagesPayload = array_values($initial['pages']);
        foreach ($pagesPayload as &$page) {
            if ($page['slug'] === 'terms-and-conditions') {
                $page['title'] = 'الشروط والأحكام المحدثة';
                $page['content'] = 'محتوى محدث بالكامل من لوحة التحكم.';
            }
            if ($page['slug'] === 'delivery-policy') {
                $page['is_published'] = false;
            }
        }
        unset($page);

        $this->putJson('/api/store/settings/pages', [
            'pricing_currency_note' => 'الأسعار بالجنيه المصري EGP فقط.',
            'contact' => [
                'email' => 'support@daralqadi.com',
                'phone' => '01012345678',
                'whatsapp' => '201012345678',
                'address' => 'عنوان جديد وسط البلد القاهرة',
                'working_hours' => 'يومياً من 10 ص إلى 10 م',
                'map_url' => 'https://maps.google.com/?q=Cairo',
            ],
            'pages' => $pagesPayload,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.contact.email', 'support@daralqadi.com')
            ->assertJsonPath('data.contact.phone', '01012345678')
            ->assertJsonPath('data.pages.terms-and-conditions.title', 'الشروط والأحكام المحدثة');

        // Public index excludes unpublished delivery-policy and reflects updated contact & note
        $publicIndex = $this->getJson('/api/store/pages')
            ->assertOk()
            ->assertJsonCount(4, 'data.pages')
            ->assertJsonPath('data.pricing_currency_note', 'الأسعار بالجنيه المصري EGP فقط.')
            ->assertJsonPath('data.contact.email', 'support@daralqadi.com')
            ->assertJsonPath('data.contact.address', 'عنوان جديد وسط البلد القاهرة');

        $slugs = array_column($publicIndex->json('data.pages'), 'slug');
        $this->assertNotContains('delivery-policy', $slugs);

        // Unpublished page returns 404 publicly
        $this->getJson('/api/store/pages/delivery-policy')->assertNotFound();

        // Updated published page returns new content
        $this->getJson('/api/store/pages/terms-and-conditions')
            ->assertOk()
            ->assertJsonPath('data.title', 'الشروط والأحكام المحدثة')
            ->assertJsonPath('data.content', 'محتوى محدث بالكامل من لوحة التحكم.');
    }

    public function test_unauthorized_user_cannot_manage_store_pages(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/store/settings/pages')->assertForbidden();
        $this->putJson('/api/store/settings/pages', [])->assertForbidden();
    }
}
