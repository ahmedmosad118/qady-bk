<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Governorate;
use Illuminate\Database\Seeder;

class GovernorateSeeder extends Seeder
{
    /**
     * Seed all 27 Egyptian governorates with a default shipping fee of 60.00 EGP.
     */
    public function run(): void
    {
        $governorates = [
            ['name' => 'القاهرة', 'name_en' => 'Cairo'],
            ['name' => 'الجيزة', 'name_en' => 'Giza'],
            ['name' => 'الإسكندرية', 'name_en' => 'Alexandria'],
            ['name' => 'الدقهلية', 'name_en' => 'Dakahlia'],
            ['name' => 'البحر الأحمر', 'name_en' => 'Red Sea'],
            ['name' => 'البحيرة', 'name_en' => 'Beheira'],
            ['name' => 'الفيوم', 'name_en' => 'Fayoum'],
            ['name' => 'الغربية', 'name_en' => 'Gharbia'],
            ['name' => 'الإسماعيلية', 'name_en' => 'Ismailia'],
            ['name' => 'المنوفية', 'name_en' => 'Menofia'],
            ['name' => 'المنيا', 'name_en' => 'Minya'],
            ['name' => 'القليوبية', 'name_en' => 'Qalyubia'],
            ['name' => 'الوادي الجديد', 'name_en' => 'New Valley'],
            ['name' => 'السويس', 'name_en' => 'Suez'],
            ['name' => 'أسوان', 'name_en' => 'Aswan'],
            ['name' => 'أسيوط', 'name_en' => 'Assiut'],
            ['name' => 'بني سويف', 'name_en' => 'Beni Suef'],
            ['name' => 'بورسعيد', 'name_en' => 'Port Said'],
            ['name' => 'دمياط', 'name_en' => 'Damietta'],
            ['name' => 'الشرقية', 'name_en' => 'Sharqia'],
            ['name' => 'جنوب سيناء', 'name_en' => 'South Sinai'],
            ['name' => 'كفر الشيخ', 'name_en' => 'Kafr El Sheikh'],
            ['name' => 'مطروح', 'name_en' => 'Matrouh'],
            ['name' => 'الأقصر', 'name_en' => 'Luxor'],
            ['name' => 'قنا', 'name_en' => 'Qena'],
            ['name' => 'شمال سيناء', 'name_en' => 'North Sinai'],
            ['name' => 'سوهاج', 'name_en' => 'Sohag'],
        ];

        foreach ($governorates as $index => $item) {
            Governorate::updateOrCreate(
                ['name' => $item['name']],
                [
                    'name_en' => $item['name_en'],
                    'shipping_fee' => '60.00',
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]
            );
        }
    }
}
