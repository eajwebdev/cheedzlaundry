<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\LaundryService;
use App\Models\PickupRequest;
use App\Models\SystemSetting;
use App\Models\SystemTrialSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Settings > Global > Online Booking: off hides booking on the public site and refuses it on the server. */
class OnlineBookingSettingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private LaundryService $service;

    private SystemSetting $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->settings = SystemSetting::query()->create([
            'business_name' => 'Cheedz Laundry Shop', 'contact_number' => '09171234567', 'business_address' => 'Kabankalan City',
            'currency' => 'PHP', 'job_order_prefix' => 'JO', 'invoice_prefix' => 'INV', 'primary_color' => '#0875B8', 'is_completed' => true,
        ]);
        SystemTrialSetting::query()->create([
            'trial_enabled' => true, 'trial_start_date' => now()->subDay()->toDateString(), 'trial_end_date' => now()->addDay()->toDateString(),
            'trial_status' => 'active', 'grace_period_days' => 0,
        ]);
        $this->branch = Branch::query()->create(['name' => 'Kabankalan Main', 'code' => 'KBK', 'is_active' => true]);
        $this->service = LaundryService::query()->create([
            'branch_id' => $this->branch->id, 'name' => 'Regular Laundry', 'pricing_type' => 'kilo', 'price' => 30,
            'is_active' => true, 'show_on_landing' => true,
        ]);
    }

    public function test_booking_is_on_by_default(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('id="book"', false)
            ->assertSee('#book"', false)
            ->assertSee('Schedule a Laundry')
            ->assertSee('id="how"', false);

        $this->post(route('booking.store'), $this->booking())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pickup_requests', 1);
    }

    public function test_off_hides_every_way_to_book_but_keeps_prices_tracking_and_contact(): void
    {
        $this->get(route('landing'))
            ->assertSee('Pickup &amp; delivery available', false)
            ->assertSee('Pickups daily');

        $this->settings->update(['online_booking_enabled' => false, 'sms_enabled' => true]);

        // Nothing on the page or in its title and description offers pickup.
        $html = strtolower($this->get(route('landing'))->getContent());
        foreach (['pickup &amp; delivery', 'pickup & delivery', 'pickup and delivery', 'pickups daily', 'when we collect'] as $promise) {
            $this->assertStringNotContainsString($promise, $html);
        }

        $this->get(route('landing'))
            ->assertOk()
            ->assertDontSee('#book"', false)
            ->assertDontSee('id="book"', false)
            ->assertDontSee(route('booking.store'), false)
            ->assertDontSee('preselect-offering', false)
            ->assertDontSee('Schedule a Laundry')
            ->assertDontSee('Book a Pickup')
            ->assertDontSee('Book a pickup')
            ->assertDontSee('#how"', false)
            ->assertDontSee('id="how"', false)
            ->assertSee('Regular Laundry')
            ->assertSee('id="track"', false)
            ->assertSee('tel:09171234567', false);

        $this->get(route('customer.register'))->assertOk()->assertDontSee('Book in a minute')->assertDontSee('book pickups')->assertDontSee('Pickup');
    }

    public function test_off_refuses_a_booking_posted_from_a_page_left_open(): void
    {
        $this->settings->update(['online_booking_enabled' => false]);

        $this->post(route('booking.store'), $this->booking())
            ->assertRedirect(route('landing'))
            ->assertSessionHas('error', fn ($message) => str_contains($message, '09171234567'));
        // Refused before the fields are even checked.
        $this->post(route('booking.store'), [])->assertRedirect(route('landing'))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('pickup_requests', 0);
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_off_keeps_a_customers_existing_bookings(): void
    {
        $customer = Customer::query()->create([
            'branch_id' => $this->branch->id, 'name' => 'Juan Dela Cruz', 'phone' => '09171112222', 'billing_type' => 'regular', 'is_active' => true, 'password' => 'secret-pass',
        ]);
        $this->actingAs($customer, 'customer')->get(route('customer.bookings.index'))->assertOk()->assertSee('#book"', false);
        $this->actingAs($customer, 'customer')->post(route('booking.store'), $this->booking())->assertSessionHasNoErrors();
        $booking = PickupRequest::query()->sole();

        $this->settings->update(['online_booking_enabled' => false]);

        $this->get(route('customer.bookings.index'))->assertOk()->assertSee($booking->reference_no)->assertDontSee('#book"', false);
        $this->get(route('customer.bookings.show', $booking))->assertOk()->assertDontSee('Book another');
        $this->patch(route('customer.bookings.cancel', $booking))->assertSessionHas('success');

        $this->post(route('booking.store'), $this->booking())->assertRedirect(route('landing'));
        $this->assertDatabaseCount('pickup_requests', 1);

        $booking->delete();
        $this->get(route('customer.bookings.index'))->assertOk()->assertSee('No bookings yet')->assertDontSee('Book your first pickup');
    }

    public function test_admin_switches_it_and_staff_can_still_book_for_a_customer(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'access' => ['settings', 'job_orders']]);

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertSee('Allow online booking');
        $this->actingAs($admin)->put(route('admin.settings.update'), $this->payload(['online_booking_enabled' => '0']))->assertSessionHasNoErrors();
        $this->assertFalse($this->settings->fresh()->acceptsOnlineBooking());

        $this->actingAs($admin)->get(route('admin.job-orders.pickup-bookings.create'))->assertOk()->assertSee('Book a pickup');

        // A form without the switch leaves it as it is.
        $this->actingAs($admin)->put(route('admin.settings.update'), $this->payload())->assertSessionHasNoErrors();
        $this->assertFalse($this->settings->fresh()->acceptsOnlineBooking());

        $this->actingAs($admin)->put(route('admin.settings.update'), $this->payload(['online_booking_enabled' => '1']))->assertSessionHasNoErrors();
        $this->assertTrue($this->settings->fresh()->acceptsOnlineBooking());
    }

    public function test_a_branch_manager_cannot_switch_it(): void
    {
        $manager = User::factory()->create(['role' => 'branch_manager', 'branch_id' => $this->branch->id, 'access' => ['settings']]);

        $this->actingAs($manager)->get(route('admin.settings.edit'))->assertOk()->assertDontSee('Allow online booking');
        $this->actingAs($manager)->put(route('admin.settings.update'), $this->payload(['online_booking_enabled' => '0']))->assertSessionHasNoErrors();

        $this->assertTrue($this->settings->fresh()->acceptsOnlineBooking());
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'branch_id' => $this->branch->id, 'branch_name' => $this->branch->name, 'branch_code' => $this->branch->code, 'branch_type' => 'full_service',
            'business_name' => 'Cheedz Laundry Shop', 'contact_number' => '09171234567', 'business_address' => 'Kabankalan City',
            'currency' => 'PHP', 'primary_color' => '#0875B8',
        ], $overrides);
    }

    private function booking(): array
    {
        return [
            'branch_id' => $this->branch->id,
            'items' => [['key' => 'service:'.$this->service->id, 'quantity' => 8]],
            'contact_name' => 'Juan Dela Cruz', 'contact_phone' => '09171112222', 'pickup_address' => 'Purok 3, Kabankalan City',
            'pickup_date' => now()->addDays(2)->toDateString(), 'pickup_slot' => '08_09', 'delivery_preference' => 'deliver', 'payment_method' => 'cash',
        ];
    }
}
