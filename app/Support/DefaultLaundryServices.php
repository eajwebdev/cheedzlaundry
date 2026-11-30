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
        //
        // There is no separate "Full Service" product: a Regular service
        // becomes Full Service on its own once a detergent AND a fabric
        // conditioner are added to the same order (see App\Support\FullService).
        return [
            // Regular: washed, dried and folded by our staff.
            ['name' => 'Regular Laundry',           'pricing_type' => 'load', 'price' => 170, 'price_unit_label' => 'per 8 kg load', 'kilos_per_load' => 8, 'category' => 'Regular', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'laundry',    'order' => 1, 'blurb' => 'Wash, dry & fold, up to 8 kg a load.']],
            ['name' => 'Blanket Regular Service',   'pricing_type' => 'load', 'price' => 170, 'price_unit_label' => 'per 4 kg load', 'kilos_per_load' => 4, 'category' => 'Regular', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'bed-double', 'order' => 2, 'blurb' => 'Blankets washed, dried & folded, up to 4 kg a load.']],
            ['name' => 'Bedsheet Regular Service',  'pricing_type' => 'load', 'price' => 170, 'price_unit_label' => 'per 4 kg load', 'kilos_per_load' => 4, 'category' => 'Regular', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'bed-double', 'order' => 3, 'blurb' => 'Bedsheets washed, dried & folded, up to 4 kg a load.']],
            ['name' => 'Comforter Regular Service', 'pricing_type' => 'load', 'price' => 170, 'price_unit_label' => 'per 4 kg load', 'kilos_per_load' => 4, 'category' => 'Regular', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'bed-double', 'order' => 4, 'blurb' => 'Comforters washed, dried & folded, up to 4 kg a load.']],

            // Wash or dry on its own, one machine load.
            ['name' => 'Wash Only', 'pricing_type' => 'load', 'price' => 70, 'price_unit_label' => 'per load', 'kilos_per_load' => 8, 'category' => 'Wash & Dry Only', 'report_category' => 'wash', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 5, 'blurb' => 'One machine wash, up to 8 kg.']],
            ['name' => 'Dry Only',  'pricing_type' => 'load', 'price' => 75, 'price_unit_label' => 'per load', 'kilos_per_load' => 8, 'category' => 'Wash & Dry Only', 'report_category' => 'dry',  'landing' => ['pinned' => true, 'icon' => 'wind',     'order' => 6, 'blurb' => 'One machine dry, up to 8 kg.']],

            // Extras added onto a load.
            ['name' => 'Extra Dry (10 minutes)',   'pricing_type' => 'custom', 'price' => 30, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'dry_extend',      'landing' => ['pinned' => true, 'icon' => 'wind',      'order' => 7,  'blurb' => 'Ten more minutes in the dryer.']],
            ['name' => 'Extra Rinse (16 minutes)', 'pricing_type' => 'custom', 'price' => 30, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'other',           'landing' => ['pinned' => true, 'icon' => 'droplets',  'order' => 8,  'blurb' => 'A 16-minute extra rinse.']],
            ['name' => 'Extra Rinse (10 minutes)', 'pricing_type' => 'custom', 'price' => 30, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'other',           'landing' => ['pinned' => true, 'icon' => 'droplets',  'order' => 9,  'blurb' => 'A 10-minute extra rinse.']],
            ['name' => 'Finishing Spray',          'pricing_type' => 'custom', 'price' => 0,  'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'finishing_spray', 'landing' => ['pinned' => true, 'icon' => 'spray-can', 'order' => 10, 'blurb' => 'Free finishing spray for your load.']],

            // Supplies the customer can add to a load. Booking::services() keeps
            // them out of the bookable list, since nobody books "Ariel" as
            // their laundry service.
            //
            // Bleach.
            ['name' => 'Zonrox Color Safe', 'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'bleach', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 11, 'blurb' => 'Color-safe bleach for your load.']],
            ['name' => 'Zonrox Original',   'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'bleach', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 12, 'blurb' => 'Original bleach for whites.']],
            // Fabric conditioner: half of what makes a load Full Service.
            ['name' => 'Downy Antibac', 'pricing_type' => 'custom', 'price' => 10, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'fabcon', 'landing' => ['pinned' => true, 'icon' => 'sparkles', 'order' => 13, 'blurb' => 'Antibacterial fabric conditioner.']],
            ['name' => 'Surf Fabcon',   'pricing_type' => 'custom', 'price' => 10, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'fabcon', 'landing' => ['pinned' => true, 'icon' => 'sparkles', 'order' => 14, 'blurb' => 'Fabric conditioner for your load.']],
            // Detergent: the other half.
            ['name' => 'Ariel', 'pricing_type' => 'custom', 'price' => 20, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'detergent', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 15, 'blurb' => 'Detergent for your load.']],
            ['name' => 'Wings', 'pricing_type' => 'custom', 'price' => 10, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'detergent', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 16, 'blurb' => 'Detergent for your load.']],
            ['name' => 'Calla', 'pricing_type' => 'custom', 'price' => 10, 'price_unit_label' => 'per load', 'category' => 'Add-ons', 'report_category' => 'detergent', 'landing' => ['pinned' => true, 'icon' => 'droplets', 'order' => 17, 'blurb' => 'Detergent for your load.']],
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

        // Retired, not deleted, so old job orders keep their category. Full
        // Service is now worked out from the add-ons on each order.
        LaundryServiceCategory::query()
            ->whereIn('name', ['Self Service', 'Full Service'])
            ->update(['is_active' => false]);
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
