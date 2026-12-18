<?php

namespace Database\Seeders;

use App\Models\ShippingZone;
use Illuminate\Database\Seeder;

/**
 * Bilal's delivery model (١٨/١٢/٢٠٢٦). Real business values, not demo data: running this
 * twice updates the same four areas instead of duplicating them.
 *
 * delivery_time is deliberately left null — the windows have not been given yet, and the
 * storefront says "to be confirmed" rather than inventing one.
 */
class DeliveryZonesSeeder extends Seeder
{
    public function run(): void
    {
        // delivery_time: the defaults Bilal set until he confirms the final windows.
        // One column edit changes what every buyer sees.
        $zones = [
            ['name' => 'الزرقا والمركز', 'fee' => 30, 'free_over' => 500, 'min_order' => 250, 'sort_order' => 1, 'delivery_time' => 'نفس اليوم'],
            ['name' => 'دمياط / دمياط الجديدة / رأس البر', 'fee' => 50, 'free_over' => 750, 'min_order' => 250, 'sort_order' => 2, 'delivery_time' => 'اليوم اللي بعده'],
            ['name' => 'الدلتا', 'fee' => 70, 'free_over' => 1000, 'min_order' => 500, 'sort_order' => 3, 'delivery_time' => '٢–٣ أيام'],
            ['name' => 'باقي مصر', 'fee' => 140, 'free_over' => 1500, 'min_order' => 500, 'sort_order' => 4, 'delivery_time' => '٣–٥ أيام'],
        ];

        foreach ($zones as $zone) {
            ShippingZone::query()->updateOrCreate(
                ['name' => $zone['name']],
                $zone + ['is_active' => true],
            );
        }
    }
}
