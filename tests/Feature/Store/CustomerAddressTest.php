<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Enums\ContactType;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_add_multiple_addresses_with_governorate_and_auto_default(): void
    {
        $cairo = Governorate::create([
            'name' => 'القاهرة',
            'name_en' => 'Cairo',
            'shipping_fee' => 50,
            'is_active' => true,
        ]);

        $giza = Governorate::create([
            'name' => 'الجيزة',
            'name_en' => 'Giza',
            'shipping_fee' => 60,
            'is_active' => true,
        ]);

        $contact = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Multi Address Customer',
            'email' => 'addr@example.com',
            'phone' => '01012340001',
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        Sanctum::actingAs($contact, ['customer']);

        $first = $this->postJson('/api/store/addresses', [
            'governorate_id' => $cairo->id,
            'label' => 'المنزل',
            'address' => '15 شارع التحرير',
            'city' => 'وسط البلد',
        ]);

        $first->assertCreated()
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.is_default', true)
            ->assertJsonPath('data.governorate.shipping_fee', '50.00');

        $second = $this->postJson('/api/store/addresses', [
            'governorate_id' => $giza->id,
            'label' => 'العمل',
            'address' => '20 شارع جامعة الدول',
            'city' => 'المهندسين',
            'is_default' => false,
        ]);

        $second->assertCreated()
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.is_default', false)
            ->assertJsonPath('data.governorate.id', $giza->id);

        $this->getJson('/api/store/addresses')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_customer_cannot_modify_or_delete_another_customers_address_idor(): void
    {
        $owner = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'phone' => '01012340003',
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        $attacker = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Attacker',
            'email' => 'attacker@example.com',
            'phone' => '01012340004',
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        $address = ContactAddress::create([
            'contact_id' => $owner->id,
            'address' => 'Private Street 1',
            'is_default' => true,
        ]);

        Sanctum::actingAs($attacker, ['customer']);

        $this->putJson("/api/store/addresses/{$address->id}", [
            'address' => 'Hacked Address',
        ])->assertStatus(404);

        $this->patchJson("/api/store/addresses/{$address->id}/default")
            ->assertStatus(404);

        $this->deleteJson("/api/store/addresses/{$address->id}")
            ->assertStatus(404);
    }

    public function test_customer_can_set_default_and_delete_address(): void
    {
        $contact = Contact::create([
            'type' => ContactType::INDIVIDUAL->value,
            'name' => 'Default Switch Customer',
            'email' => 'switch@example.com',
            'phone' => '01012340005',
            'is_customer' => true,
            'is_from_website' => true,
            'is_active' => true,
        ]);

        $addr1 = ContactAddress::create([
            'contact_id' => $contact->id,
            'address' => 'Address 1',
            'is_default' => true,
        ]);

        $addr2 = ContactAddress::create([
            'contact_id' => $contact->id,
            'address' => 'Address 2',
            'is_default' => false,
        ]);

        Sanctum::actingAs($contact, ['customer']);

        $this->patchJson("/api/store/addresses/{$addr2->id}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertFalse($addr1->fresh()->is_default);

        $this->deleteJson("/api/store/addresses/{$addr2->id}")
            ->assertOk();

        // Remaining address automatically promoted to default
        $this->assertTrue($addr1->fresh()->is_default);
    }
}
