<?php

namespace Database\Seeders;

use App\Models\LaundryServiceCategory;
use App\Support\Booking;
use Illuminate\Database\Seeder;

class LaundryServiceCategorySeeder extends Seeder
{
    public function run(): void
    {
        // The groups on the Cheedz price board.
        $categories = [
            // Full Service is not a category of its own: a Regular service is
            // renamed Full Service when a detergent and a fabcon are added.
            ['name' => 'Regular',         'visibility' => 'all', 'sort_order' => 1],
            ['name' => 'Wash & Dry Only', 'visibility' => 'all', 'sort_order' => 2],
            ['name' => 'Add-ons',         'visibility' => 'all', 'sort_order' => 3],
        ];

        foreach ($categories as $category) {
            LaundryServiceCategory::updateOrCreate(
                ['name' => $category['name']],
                ['visibility' => $category['visibility'], 'is_addon' => $category['name'] === Booking::ADDON_CATEGORY, 'sort_order' => $category['sort_order'], 'is_active' => true]
            );
        }

        // Retire the previous default categories rather than deleting them, so
        // old job orders keep their category. Active categories become report
        // columns, and these would otherwise sit there empty.
        LaundryServiceCategory::query()
            ->whereIn('name', ['Small Machine', 'Big Machine', 'Delivery', 'Special Items', 'Establishment', 'For Sale Items', 'Extra Services', 'Self Service', 'Full Service'])
            ->update(['is_active' => false]);
    }
}
