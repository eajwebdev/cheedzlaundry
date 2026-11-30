<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\JobOrder;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finished laundry that is not paid yet gets a tag with JO #, name and balance. */
class UnpaidTagTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private function order(string $status, float $total, float $paid): JobOrder
    {
        $customer = Customer::create(['branch_id' => $this->branch->id, 'name' => 'Maria Clara', 'phone' => '09171234567']);

        return JobOrder::create([
            'branch_id' => $this->branch->id, 'customer_id' => $customer->id,
            'created_by' => auth()->id(), 'job_order_number' => 'JO-TAG-'.$status,
            'status' => $status, 'transaction_type' => 'walk_in',
            'subtotal' => $total, 'discount' => 0, 'tax' => 0, 'total' => $total,
            'paid_amount' => $paid, 'balance' => $total - $paid,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        SystemSetting::create([
            'business_name' => 'Cheedz Laundry Shop', 'currency' => 'PHP',
            'job_order_prefix' => 'JO', 'invoice_prefix' => 'INV', 'is_completed' => true,
        ]);
        $this->branch = Branch::create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
    }

    public function test_the_tag_shows_jo_number_name_and_balance(): void
    {
        $order = $this->order('ready_for_pickup', 370, 100);

        $this->get(route('admin.job-orders.unpaid-tag', $order))
            ->assertOk()
            ->assertSee('UNPAID')
            ->assertSee('JO-TAG-ready_for_pickup')
            ->assertSee('Maria Clara')
            
            ->assertSee('PHP 270.00');
    }

    public function test_the_print_button_shows_only_for_finished_unpaid_orders(): void
    {
        $unpaidReady = $this->order('ready_for_pickup', 200, 0);
        $paidReady = $this->order('ready_for_delivery', 200, 200);
        $unpaidWashing = $this->order('washing', 200, 0);

        $page = $this->get(route('admin.job-orders.index', ['branch_id' => $this->branch->id]))->assertOk();
        $page->assertSee(route('admin.job-orders.unpaid-tag', $unpaidReady), false);
        $page->assertDontSee(route('admin.job-orders.unpaid-tag', $paidReady), false);
        $page->assertDontSee(route('admin.job-orders.unpaid-tag', $unpaidWashing), false);

        $this->get(route('admin.job-orders.show', $unpaidReady))->assertOk()->assertSee('Unpaid Tag');
        $this->get(route('admin.job-orders.show', $paidReady))->assertOk()->assertDontSee('Unpaid Tag');
    }

    public function test_staff_from_another_branch_cannot_print_it(): void
    {
        $order = $this->order('ready_for_pickup', 200, 0);
        $other = Branch::create(['name' => 'Other', 'code' => 'OTH', 'is_active' => true]);

        $this->actingAs(User::factory()->create(['role' => 'cashier', 'branch_id' => $other->id]))
            ->get(route('admin.job-orders.unpaid-tag', $order))
            ->assertForbidden();
    }
}
