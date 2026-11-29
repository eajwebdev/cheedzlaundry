<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchBillingRecord;
use App\Models\SystemSetting;
use App\Models\SystemTrialSetting;
use App\Models\User;
use App\Services\SubscriptionBillingService;
use Database\Seeders\SubscriptionBillingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The terms of quotation EAJ-2026-013, due on the 17th from December 2026. */
class SubscriptionBillingSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 09:00:00');
    }

    private function branch(array $overrides = []): Branch
    {
        return Branch::query()->create(array_merge([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'address' => 'Kabankalan City',
            'is_active' => true,
            'machine_count' => 3,
        ], $overrides));
    }

    public function test_it_sets_the_price_the_trial_and_the_first_bill(): void
    {
        $branch = $this->branch();

        $this->seed(SubscriptionBillingSeeder::class);

        $this->assertSame('4499.00', $branch->fresh()->subscription_price);

        $trial = SystemTrialSetting::current();
        $this->assertSame('2026-11-30', $trial->trial_start_date->toDateString());
        $this->assertSame('2026-12-16', $trial->trial_end_date->toDateString());
        $this->assertSame('active', $trial->trial_status);

        $bill = BranchBillingRecord::query()->sole();
        $this->assertSame('4499.00', $bill->amount);
        $this->assertSame('unpaid', $bill->status);
        $this->assertSame('2026-12-17', $bill->due_date->toDateString());
        $this->assertSame('2026-12-17', $bill->subscription_start_date->toDateString());
        $this->assertSame('2027-01-16', $bill->subscription_end_date->toDateString());
    }

    public function test_running_it_again_leaves_changed_settings_alone(): void
    {
        $branch = $this->branch(['subscription_price' => 999]);
        $this->seed(SubscriptionBillingSeeder::class);

        BranchBillingRecord::query()->sole()->update(['status' => 'paid', 'amount' => 1200]);
        SystemTrialSetting::current()->update(['trial_end_date' => '2026-12-20']);

        $this->seed(SubscriptionBillingSeeder::class);

        $this->assertSame('999.00', $branch->fresh()->subscription_price);
        $bill = BranchBillingRecord::query()->sole();
        $this->assertSame(['paid', '1200.00'], [$bill->status, $bill->amount]);
        $this->assertSame('2026-12-20', SystemTrialSetting::current()->trial_end_date->toDateString());
    }

    /** Additional branches are quoted separately. */
    public function test_only_the_first_active_branch_is_priced_and_billed(): void
    {
        $closed = $this->branch(['is_active' => false, 'code' => 'OLD']);
        $first = $this->branch();
        $second = $this->branch(['name' => 'Second Branch', 'code' => 'SEC']);

        $this->seed(SubscriptionBillingSeeder::class);

        $this->assertNull($closed->fresh()->subscription_price);
        $this->assertSame('4499.00', $first->fresh()->subscription_price);
        $this->assertNull($second->fresh()->subscription_price);
        $this->assertSame($first->id, BranchBillingRecord::query()->sole()->branch_id);
    }

    public function test_seeding_after_the_first_cycle_is_over_creates_no_overdue_bill(): void
    {
        $this->travelTo('2027-01-17 09:00:00');
        $this->branch();

        $this->seed(SubscriptionBillingSeeder::class);

        $this->assertSame(0, BranchBillingRecord::query()->count());
    }

    public function test_staff_are_free_until_the_17th_and_locked_only_after_three_days_late(): void
    {
        SystemSetting::query()->create([
            'business_name' => 'Cheedz Laundry Shop', 'contact_number' => '09171234567', 'business_address' => 'Kabankalan City',
            'currency' => 'PHP', 'job_order_prefix' => 'JO', 'invoice_prefix' => 'INV', 'is_completed' => true,
        ]);
        $branch = $this->branch();
        $this->seed(SubscriptionBillingSeeder::class);
        $cashier = User::factory()->create(['role' => 'cashier', 'branch_id' => $branch->id, 'access' => ['dashboard']]);
        $locked = 'Your subscription is overdue. Please pay to continue';

        // Trial, due date, and three days late all work; nothing extra is billed.
        foreach (['2026-11-30', '2026-12-16', '2026-12-17', '2026-12-20'] as $date) {
            $this->travelTo($date.' 09:00:00');
            $this->actingAs($cashier)->get(route('dashboard'))->assertOk()->assertDontSee($locked);
        }
        $bill = BranchBillingRecord::query()->sole();
        $this->assertSame('2026-12-17', $bill->due_date->toDateString());

        // The fourth day is locked. The public site stays online.
        $this->travelTo('2026-12-21 09:00:00');
        $this->actingAs($cashier)->get(route('dashboard'))->assertSee($locked);
        auth('web')->logout();
        $this->get(route('landing'))->assertOk();

        // Paying it opens the system and bills the next 17th at the same price.
        app(SubscriptionBillingService::class)->markPaidAndRenew($bill, ['payment_method' => 'Cash']);
        $this->actingAs($cashier)->get(route('dashboard'))->assertOk()->assertDontSee($locked);
        $next = BranchBillingRecord::query()->where('status', 'unpaid')->sole();
        $this->assertSame('2027-01-17', $next->due_date->toDateString());
        $this->assertSame('4499.00', $next->amount);
    }
}
