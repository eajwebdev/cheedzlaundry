<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Inventory;
use App\Models\LaundryService;
use App\Models\ServiceInventoryUsage;

class DefaultServiceInventoryUsages
{
    /**
     * What a service takes out of stock when it is sold.
     *
     * Only the services the price list actually sells appear here; the old
     * per-item catalogue (comforter sizes, dry cleaning, rugs and so on) is
     * gone, and rules for services that no longer exist only ever matched
     * nothing.
     *
     * Full Service goes home folded in a bag, one per load. Detergent and
     * fabric conditioner are deducted through the supply add-ons the customer
     * picks, so the wash and dry services carry no recipe of their own.
     */
    public static function rules(): array
    {
        return [
            // Regular services go home folded in a bag, one per load.
            'Regular Laundry' => ['Plastic Packaging' => 1],
            'Blanket Regular Service' => ['Plastic Packaging' => 1],
            'Bedsheet Regular Service' => ['Plastic Packaging' => 1],
            'Comforter Regular Service' => ['Plastic Packaging' => 1],
            'Ariel' => ['Detergent Powder' => 0.10],
            'Wings' => ['Detergent Powder' => 0.10],
            'Calla' => ['Detergent Powder' => 0.10],
            'Downy Antibac' => ['Downy Antibac Fabric Conditioner' => 1],
            'Surf Fabcon' => ['Surf Fabric Conditioner' => 1],
            'Zonrox Color Safe' => ['Bleach' => 0.05],
            'Zonrox Original' => ['Bleach' => 0.05],
            'Finishing Spray' => ['Finishing Spray' => 3.5],
            'Vinegar' => ['Vinegar' => 1],
        ];
    }

    public static function seedForBranch(Branch $branch): void
    {
        $services = LaundryService::query()
            ->where('branch_id', $branch->id)
            ->get()
            ->keyBy('name');

        $inventory = Inventory::query()
            ->where('branch_id', $branch->id)
            ->get();

        foreach (self::rules() as $serviceName => $items) {
            $service = $services->get($serviceName);

            if (! $service) {
                continue;
            }

            $syncedInventoryIds = [];

            foreach ($items as $inventoryName => $quantity) {
                $stock = self::findStockForBranch($inventory, $inventoryName);

                if (! $stock) {
                    continue;
                }

                $syncedInventoryIds[] = $stock->id;

                ServiceInventoryUsage::updateOrCreate(
                    [
                        'laundry_service_id' => $service->id,
                        'inventory_id' => $stock->id,
                    ],
                    ['quantity' => $quantity]
                );
            }
        }
    }

    private static function findStockForBranch($inventoryCollection, string $preferredName): ?Inventory
    {
        $direct = $inventoryCollection->firstWhere('name', $preferredName);
        if ($direct) {
            return $direct;
        }

        return match ($preferredName) {
            'Detergent Powder' => $inventoryCollection->first(fn ($item) => InventoryConsumption::isDetergent($item->sku, $item->name)),
            'Fabric Conditioner' => $inventoryCollection->first(fn ($item) => InventoryConsumption::isFabricConditioner($item->sku, $item->name)),
            'Plastic Packaging' => $inventoryCollection->first(fn ($item) => InventoryConsumption::isPlasticBag($item->sku, $item->name)),
            default => null,
        };
    }
}
