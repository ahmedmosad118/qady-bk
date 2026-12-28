<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\Store\StorePageDefaults;
use App\Services\Store\StorePageService;
use Illuminate\Database\Seeder;

class StorePagesSeeder extends Seeder
{
    public function run(): void
    {
        Setting::query()->firstOrCreate(
            ['type' => StorePageService::SETTING_TYPE],
            ['data' => StorePageDefaults::settings()]
        );
    }
}
