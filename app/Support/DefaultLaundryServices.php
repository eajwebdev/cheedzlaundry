<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\LaundryService;
use App\Models\LaundryServiceCategory;
use App\Models\ServicePreset;

class DefaultLaundryServices
{
    public static function all(): array
    {
        // The Cheedz Laundry Shop price board, priced per machine load.
        return [
            // Regular: we run the machines for you.
            ['name' => 'Regular Wash',       'pricing_type' => 'load', 'price' => 70,  'price_unit_label' => 'per load', 'category' => 'Regular', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'laundry', 'order' => 1, 'blurb' => 'One machine wash, run by our staff.']],
            ['name' => 'Regular Dry',        'pricing_type' => 'load', 'price' => 75,  'price_unit_label' => 'per load', 'category' => 'Regular', 'report_category' => 'dry',  'landing' => ['pinned' => true, 'icon' => 'wind', 'order' => 2, 'blurb' => 'One machine dry, run by our staff.']],
            ['name' => 'Regular Wash & Dry', 'pricing_type' => 'load', 'price' => 145, 'price_unit_label' => 'per load', 'category' => 'Regular', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'laundry', 'order' => 3, 'blurb' => 'Washed and dried, ready for you to fold.']],

            // Self Service: the customer runs the machine in the shop, so these
            // are sold at the counter and are not pinned as pickup bookings.
            ['name' => 'Self-Service Wash',       'pricing_type' => 'load', 'price' => 70,  'price_unit_label' => 'per load', 'kilos_per_load' => 8, 'category' => 'Self Service', 'report_category' => 'wash'],
            ['name' => 'Self-Service Dry',        'pricing_type' => 'load', 'price' => 75,  'price_unit_label' => 'per load', 'kilos_per_load' => 8, 'category' => 'Self Service', 'report_category' => 'dry'],
            ['name' => 'Self-Service Wash & Dry', 'pricing_type' => 'load', 'price' => 145, 'price_unit_label' => 'per load', 'kilos_per_load' => 8, 'category' => 'Self Service', 'report_category' => 'wash'],

            // Full Service: washed, dried and folded for you.
            ['name' => 'Full Service Wash, Dry & Fold', 'pricing_type' => 'load', 'price' => 170, 'price_unit_label' => 'per load', 'category' => 'Full Service', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'shirt', 'order' => 4, 'blurb' => 'Washed, dried and neatly folded, ready to put away.']],

            // Other services on the board, added onto a load.
            ['name' => 'Extra Rinse / Extra Wash', 'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'other', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 5, 'blurb' => 'One more rinse or wash cycle for your load.']],
            ['name' => 'Extra Rinse (16 minutes)', 'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'other', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 6, 'blurb' => 'A 16-minute extra rinse.']],
            ['name' => 'Extra Dry (10 minutes)',   'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'dry',   'landing' => ['pinned' => true, 'icon' => 'wind', 'order' => 7, 'blurb' => 'Ten more minutes in the dryer.']],

            // Supplies the customer can add to a load: detergent, fabric
            // conditioner and finishing spray. Not on the price board, but kept
            // because stock tracking deducts them. Booking::services() keeps
            // them out of the bookable list, since nobody books "Ariel" as
            // their laundry service.
            ['name' => 'Ariel Detergent',            'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'detergent', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 8, 'blurb' => 'Optional detergent for your load.']],
            ['name' => 'Tide Detergent',             'pricing_type' => 'custom', 'price' => 18, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'detergent', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 9, 'blurb' => 'Optional detergent for your load.']],
            ['name' => 'Downy Mystique',             'pricing_type' => 'custom', 'price' => 10, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'fabcon', 'landing' => ['pinned' => true, 'icon' => 'sparkles', 'order' => 10, 'blurb' => 'Optional fabric conditioner for your load.']],
            ['name' => 'Downy Sunrise',              'pricing_type' => 'custom', 'price' => 10, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'fabcon', 'landing' => ['pinned' => true, 'icon' => 'sparkles', 'order' => 11, 'blurb' => 'Optional fabric conditioner for your load.']],
            ['name' => 'Finishing Spray',             'pricing_type' => 'custom', 'price' => 0,  'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'finishing_spray', 'landing' => ['pinned' => true, 'icon' => 'spray-can', 'order' => 12, 'blurb' => 'Optional finishing spray for your load.']],
            // Free odor treatment for smelly laundry, measured in ml. Staff
            // only: it replaces the fabric conditioner, so it is not pinned.
            ['name' => 'Vinegar',                    'pricing_type' => 'ml',     'price' => 0,  'price_unit_label' => 'per ml',   'category' => 'Add-ons', 'report_category' => 'vinegar'],
        ];
    }

    public static function presets(): array
    {
        // The price list sells no bundles. Returning none also clears the old
        // machine-based presets from each branch on re-seed.
        return [];
    }

    public static function seedForBranch(Branch $branch): void
    {
        self::ensureCategories();

        $categoryMap = LaundryServiceCategory::pluck('id', 'name')->all();
        $names = array_column(self::all(), 'name');

        LaundryService::where('branch_id', $branch->id)
            ->whereNotIn('name', $names)
            ->delete();

        foreach (self::all() as $service) {
            $existing = LaundryService::withTrashed()
                ->where('branch_id', $branch->id)
                ->where('name', $service['name'])
                ->first();

            $attributes = [
                'pricing_type' => $service['pricing_type'],
                'service_category_id' => $categoryMap[$service['category']] ?? null,
                'report_category' => $service['report_category'],
                'price' => $service['price'],
                'minimum_kilos' => $service['minimum_kilos'] ?? null,
                'kilos_per_load' => $service['kilos_per_load'] ?? null,
                'price_unit_label' => $service['price_unit_label'] ?? null,
                'is_active' => true,
                'deleted_at' => null,
            ];

            if ($existing) {
                // Landing-page presentation is deliberately left alone here, so
                // re-running the seeder never undoes what staff have pinned.
                $existing->forceFill($attributes)->save();

                continue;
            }

            $landing = $service['landing'] ?? [];

            LaundryService::create($attributes + [
                'branch_id' => $branch->id,
                'name' => $service['name'],
                'show_on_landing' => (bool) ($landing['pinned'] ?? false),
                'landing_blurb' => $landing['blurb'] ?? null,
                'landing_icon' => $landing['icon'] ?? null,
                'landing_sort_order' => (int) ($landing['order'] ?? 0),
            ]);
        }

        self::seedPresetsForBranch($branch, $categoryMap);
    }

    private static function ensureCategories(): void
    {
        $categories = collect(self::all())
            ->pluck('category')
            ->unique()
            ->values();

        foreach ($categories as $index => $name) {
            LaundryServiceCategory::updateOrCreate(
                ['name' => $name],
                ['visibility' => 'all', 'is_addon' => $name === Booking::ADDON_CATEGORY, 'sort_order' => $index + 1, 'is_active' => true]
            );
        }
    }

    private static function seedPresetsForBranch(Branch $branch, array $categoryMap): void
    {
        $serviceMap = LaundryService::query()
            ->where('branch_id', $branch->id)
            ->get()
            ->keyBy('name');
        $presetNames = array_column(self::presets(), 'name');

        // whereNotIn with an empty list matches nothing in SQL, so clearing the
        // bundles has to be its own case — otherwise retired bundles stay
        // pinned to the public site forever.
        ServicePreset::query()
            ->where('branch_id', $branch->id)
            ->when($presetNames !== [], fn ($query) => $query->whereNotIn('name', $presetNames))
            ->delete();

        foreach (self::presets() as $definition) {
            $preset = ServicePreset::query()
                ->where('branch_id', $branch->id)
                ->where('name', $definition['name'])
                ->first();

            $attributes = [
                'service_category_id' => $categoryMap[$definition['category']] ?? null,
                'sort_order' => $definition['sort_order'],
                'is_active' => true,
            ];

            if ($preset) {
                // Landing presentation is left alone on re-seed.
                $preset->forceFill($attributes)->save();
            } else {
                $landing = $definition['landing'] ?? [];

                $preset = ServicePreset::create($attributes + [
                    'branch_id' => $branch->id,
                    'name' => $definition['name'],
                    'show_on_landing' => (bool) ($landing['pinned'] ?? false),
                    'landing_blurb' => $landing['blurb'] ?? null,
                    'landing_icon' => $landing['icon'] ?? null,
                    'landing_sort_order' => (int) ($landing['order'] ?? 0),
                ]);
            }

            $serviceIds = [];

            foreach ($definition['items'] as $serviceName => $quantity) {
                $service = $serviceMap->get($serviceName);

                if (! $service) {
                    continue;
                }

                $serviceIds[] = $service->id;
                $preset->items()->updateOrCreate(
                    ['laundry_service_id' => $service->id],
                    ['quantity' => $quantity]
                );
            }

            $preset->items()->whereNotIn('laundry_service_id', $serviceIds)->delete();
        }
    }
}
