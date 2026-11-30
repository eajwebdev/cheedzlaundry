<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\LaundryService;
use App\Models\LaundryServiceCategory;
use App\Models\PickupRequest;
use App\Models\SystemSetting;
use App\Models\SystemTrialSetting;
use App\Support\Booking;
use App\Support\FullService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A Regular service becomes Full Service once a detergent AND a fabric
 * conditioner are on the same order. With only one of the two it stays
 * Regular. The price never changes, only the name.
 */
class FullServiceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private LaundryService $regular;

    private LaundryService $ariel;

    private LaundryService $downy;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::query()->create([
            'business_name' => 'Cheedz Laundry Shop',
            'contact_number' => '09171234567',
            'currency' => 'PHP',
            'job_order_prefix' => 'JO',
            'invoice_prefix' => 'INV',
            'primary_color' => '#0875B8',
            'is_completed' => true,
        ]);

        SystemTrialSetting::query()->create([
            'trial_enabled' => true,
            'trial_start_date' => now()->subDay()->toDateString(),
            'trial_end_date' => now()->addDay()->toDateString(),
            'trial_status' => 'active',
            'grace_period_days' => 0,
        ]);

        $this->branch = Branch::query()->create([
            'name' => 'Kabankalan Main',
            'code' => 'KBK',
            'is_active' => true,
        ]);

        $addons = LaundryServiceCategory::query()->create([
            'name' => Booking::ADDON_CATEGORY,
            'visibility' => 'all',
            'is_addon' => true,
            'sort_order' => 9,
            'is_active' => true,
        ]);

        $this->regular = LaundryService::query()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Regular Laundry',
            'pricing_type' => 'load',
            'kilos_per_load' => 8,
            'price' => 170,
            'report_category' => 'wash',
            'is_active' => true,
            'show_on_landing' => true,
        ]);

        $addon = fn (string $name, string $category, float $price) => LaundryService::query()->create([
            'branch_id' => $this->branch->id,
            'service_category_id' => $addons->id,
            'name' => $name,
            'pricing_type' => 'custom',
            'price' => $price,
            'report_category' => $category,
            'is_active' => true,
            'show_on_landing' => true,
        ]);

        $this->ariel = $addon('Ariel', 'detergent', 20);
        $this->downy = $addon('Downy Antibac', 'fabcon', 10);
    }

    private function book(array $items): PickupRequest
    {
        $this->post(route('booking.store'), [
            'branch_id' => $this->branch->id,
            'items' => $items,
            'contact_name' => 'Juan Dela Cruz',
            'contact_phone' => '09171234567',
            'pickup_address' => 'Purok 3, Brgy. Uno, Kabankalan City',
            'pickup_date' => now()->addDays(2)->toDateString(),
            'pickup_slot' => array_key_first(Booking::slots()),
            'delivery_preference' => 'deliver',
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        return PickupRequest::query()->latest('id')->with('items')->firstOrFail();
    }

    public function test_renaming_rules(): void
    {
        $this->assertSame('Full Service Laundry', FullService::rename('Regular Laundry'));
        $this->assertSame('Comforter Full Service', FullService::rename('Comforter Regular Service'));
        $this->assertSame('Wash Only', FullService::nameFor('Wash Only', true));
        $this->assertSame('Regular Laundry', FullService::nameFor('Regular Laundry', false));

        $this->assertTrue(FullService::qualifies(['wash', 'detergent', 'fabcon']));
        $this->assertFalse(FullService::qualifies(['wash', 'detergent']));
        $this->assertFalse(FullService::qualifies(['wash', 'fabcon']));
    }

    public function test_detergent_and_fabcon_turn_a_regular_booking_into_full_service(): void
    {
        $booking = $this->book([
            ['key' => 'service:'.$this->regular->id, 'quantity' => 8],
            ['key' => 'service:'.$this->ariel->id, 'quantity' => 1],
            ['key' => 'service:'.$this->downy->id, 'quantity' => 1],
        ]);

        $this->assertSame('Full Service Laundry', $booking->service_name);
        $this->assertSame('Full Service Laundry', $booking->items->firstWhere('is_addon', false)->service_name);
        // Only the name changes: 170 + 20 + 10.
        $this->assertSame('200.00', $booking->estimated_total);
    }

    public function test_only_one_of_the_two_stays_regular(): void
    {
        $withDetergent = $this->book([
            ['key' => 'service:'.$this->regular->id, 'quantity' => 8],
            ['key' => 'service:'.$this->ariel->id, 'quantity' => 1],
        ]);
        $withFabcon = $this->book([
            ['key' => 'service:'.$this->regular->id, 'quantity' => 8],
            ['key' => 'service:'.$this->downy->id, 'quantity' => 1],
        ]);

        $this->assertSame('Regular Laundry', $withDetergent->service_name);
        $this->assertSame('Regular Laundry', $withFabcon->service_name);
    }

    public function test_the_seeder_writes_the_new_price_board(): void
    {
        $this->seed([\Database\Seeders\LaundryServiceCategorySeeder::class, \Database\Seeders\LaundryServiceSeeder::class]);

        $prices = LaundryService::query()->where('branch_id', $this->branch->id)->pluck('price', 'name')->map(fn ($price) => (float) $price)->all();

        $this->assertSame(170.0, $prices['Regular Laundry']);
        $this->assertSame(170.0, $prices['Blanket Regular Service']);
        $this->assertSame(170.0, $prices['Bedsheet Regular Service']);
        $this->assertSame(170.0, $prices['Comforter Regular Service']);
        $this->assertSame(70.0, $prices['Wash Only']);
        $this->assertSame(75.0, $prices['Dry Only']);
        $this->assertSame(30.0, $prices['Extra Dry (10 minutes)']);
        $this->assertSame(0.0, $prices['Finishing Spray']);
        $this->assertSame(10.0, $prices['Surf Fabcon']);
        $this->assertSame(10.0, $prices['Wings']);
        $this->assertArrayNotHasKey('Full Service Wash, Dry & Fold', $prices);

        $this->assertSame(
            ['Ariel', 'Calla', 'Wings'],
            LaundryService::query()->where('branch_id', $this->branch->id)->where('report_category', 'detergent')->orderBy('name')->pluck('name')->all()
        );
        $this->assertSame(
            ['Downy Antibac', 'Surf Fabcon'],
            LaundryService::query()->where('branch_id', $this->branch->id)->where('report_category', 'fabcon')->orderBy('name')->pluck('name')->all()
        );
        $this->assertSame(8.0, (float) LaundryService::query()->where('name', 'Regular Laundry')->value('kilos_per_load'));
        $this->assertSame(4.0, (float) LaundryService::query()->where('name', 'Comforter Regular Service')->value('kilos_per_load'));
    }

    public function test_the_landing_page_explains_full_service_with_live_prices(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('Make it Full Service', false)
            ->assertSee('Regular + Detergent + Fabcon', false)
            // 170 + cheapest detergent 20 + cheapest fabcon 10.
            ->assertSee('from ₱200', false);
    }
}
