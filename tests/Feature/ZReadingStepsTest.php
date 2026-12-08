<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\CashOpening;
use App\Models\Customer;
use App\Models\CycleRecord;
use App\Models\JobOrder;
use App\Models\Payment;
use App\Models\SystemSetting;
use App\Models\SystemTrialSetting;
use App\Models\User;
use App\Models\ZReading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Acceptance tests from the Z-Reading Rebuild spec (Nov 06 real numbers). */
class ZReadingStepsTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-11-06';

    private Branch $branch;

    private User $admin;

    private User $attendant;

    private JobOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::DATE.' 18:00:00');

        SystemSetting::query()->create([
            'business_name' => 'Cheedz Laundry Shop', 'contact_number' => '09171234567', 'business_address' => 'Kabankalan City',
            'currency' => 'PHP', 'job_order_prefix' => 'JO', 'invoice_prefix' => 'INV', 'is_completed' => true,
        ]);
        SystemTrialSetting::query()->create([
            'trial_enabled' => true, 'trial_start_date' => now()->subDay(), 'trial_end_date' => now()->addDays(5),
            'trial_status' => 'active', 'grace_period_days' => 0,
        ]);
        $this->branch = Branch::query()->create(['name' => 'Main Branch', 'code' => 'MAIN', 'machine_count' => 2, 'titan_machine_numbers' => [2], 'is_active' => true]);
        $access = ['petty_cash', 'expenses', 'z_readings'];
        $this->attendant = User::factory()->create(['role' => 'cashier', 'branch_id' => $this->branch->id, 'access' => $access]);
        $this->admin = User::factory()->create(['role' => 'admin', 'branch_id' => $this->branch->id, 'access' => $access]);

        // Nov 05 closing: float ₱136, wallet ₱4,000, sealed bag ₱1,600, counters at 100/200.
        ZReading::query()->create([
            'branch_id' => $this->branch->id, 'reading_number' => 'ZR-NOV05', 'business_date' => '2026-11-05',
            'signature_name' => 'Cashier', 'float_for_tomorrow' => 136, 'deposit_bag_amount' => 1600,
            'actual_gcash_amount' => 4000, 'actual_cash_amount' => 1736, 'status' => 'balanced',
            'machine_counters' => [
                1 => ['wash' => ['ending' => 100], 'dry' => ['ending' => 200]],
                2 => ['wash' => ['ending' => 100], 'dry' => ['ending' => 200]],
            ],
        ]);
        $this->openShop(self::DATE, 136, 136, 1600);

        $this->order = $this->sale(self::DATE, 'JO-0412', 1678, 'cash');
        $this->sale(self::DATE, 'JO-0413', 253, 'gcash');
    }

    public function test_nov_06_balances_with_an_explained_machine_and_adds_the_missing_cycle(): void
    {
        $payload = $this->payload();
        $payload['machine_counters'][1]['wash'] = ['count' => 1, 'non_job_cycles' => ['not_recorded' => 1], 'jo_ref' => 'JO-0412'];

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $payload)->assertSessionHasNoErrors();

        $z = $this->z();
        $this->assertSame('balanced', $z->status);
        $this->assertSame('explained', $z->machine_counters[1]['wash']['reconciliation_status']);
        $this->assertSame('JO-0412', $z->machine_counters[1]['wash']['jo_ref']);
        $this->assertSame(1, CycleRecord::query()->where('job_order_id', $this->order->id)->where('machine_number', 1)->count());
        $this->assertSame('1814.00', $z->expected_cash_drawer_amount);
        $this->assertSame('0.00', $z->cash_diff);
        $this->assertSame($this->attendant->id, $z->closed_by);
    }

    public function test_machines_that_do_not_match_never_block_the_save(): void
    {
        $this->wash(machine: 2);
        $payload = $this->payload(['machine_counters' => [
            1 => ['wash' => ['count' => 3], 'dry' => ['count' => 1, 'non_job_cycles' => ['not_recorded' => 1]]],
            2 => ['wash' => ['count' => 0], 'dry' => ['count' => 1, 'non_job_cycles' => ['not_recorded' => 1], 'jo_ref' => 'JO-NOPE']],
        ]]);

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'JO-NOPE'));

        $z = $this->z();
        $this->assertSame('off', $z->machine_counters[1]['wash']['reconciliation_status']);
        $this->assertSame(3, $z->machine_counters[1]['wash']['unexplained_cycles']);
        $this->assertSame('off', $z->machine_counters[1]['dry']['reconciliation_status']);
        $this->assertSame('counter_low', $z->machine_counters[2]['wash']['reconciliation_status']);
        $this->assertSame(-1, $z->machine_counters[2]['wash']['unexplained_cycles']);
        $this->assertSame('off', $z->machine_counters[2]['dry']['reconciliation_status']);
        $this->assertSame(4, $z->machinesOff());
        // Only the real job-order wash exists: an unfinished reason adds no cycle.
        $this->assertSame(1, CycleRecord::query()->count());
        $this->actingAs($this->admin)->get(route('admin.z-readings.index'))->assertOk()->assertSee('unexplained');
    }

    public function test_a_reason_count_larger_than_the_difference_adds_no_cycles(): void
    {
        $payload = $this->payload(['machine_counters' => [
            1 => ['wash' => ['count' => 1, 'non_job_cycles' => ['not_recorded' => 500], 'jo_ref' => 'JO-0412']],
        ]]);

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $payload)->assertSessionHasNoErrors();

        $this->assertSame('off', $this->z()->machine_counters[1]['wash']['reconciliation_status']);
        $this->assertSame(0, CycleRecord::query()->count());
    }

    public function test_cash_over_and_gcash_short_each_show_in_their_own_step_and_save_without_a_remark(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload(['cash_count' => ['1' => 1864], 'actual_gcash_amount' => 4203]))
            ->assertSessionHasNoErrors();

        $z = $this->z();
        $this->assertSame('50.00', $z->cash_diff);
        $this->assertSame('-50.00', $z->gcash_diff);
        $this->assertSame('with_over_short', $z->status);
        $alert = ActivityLog::query()->where('action', 'shop_cash_alert')->sole()->properties['message'];
        $this->assertStringContainsString('Cash over ₱50.00', $alert);
        $this->assertStringContainsString('GCash short ₱50.00', $alert);
    }

    public function test_gcash_carries_the_wallet_and_an_owner_transfer_lowers_it(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload([
            'actual_gcash_amount' => 238, 'gcash_transfer' => 1, 'gcash_transfer_amount' => 4000, 'gcash_transfer_fee' => 15,
        ]))->assertSessionHasErrors('gcash_transfer_ref');

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload([
            'actual_gcash_amount' => 238, 'gcash_transfer' => 1, 'gcash_transfer_amount' => 4000, 'gcash_transfer_fee' => 15, 'gcash_transfer_ref' => '9031 552 718406',
        ]))->assertSessionHasNoErrors();

        $z = $this->z();
        $this->assertSame('4000.00', $z->gcash_opening);
        $this->assertSame('238.00', $z->expected_gcash_amount); // 4,000 + 253 − 4,000 − 15
        $this->assertSame('0.00', $z->gcash_diff);
        $this->assertSame('9031 552 718406', $z->gcash_transfer_ref);
    }

    public function test_closing_takes_all_the_cash_with_no_float_bag_or_deposit(): void
    {
        // Leftover fields from the old screen are ignored.
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload([
            'float_for_tomorrow' => 500, 'deposit_slip_amount' => 1500, 'deposit_slip_ref' => '0045821',
        ]))->assertSessionHasNoErrors();

        $z = $this->z()->getAttributes();
        $this->assertNull($z['float_for_tomorrow']);
        $this->assertNull($z['deposit_bag_amount']);
        $this->assertNull($z['deposit_slip_amount']);
        $this->assertNull($z['deposit_slip_ref']);
        $this->assertSame('balanced', $z['status']);
    }

    public function test_the_z_screen_has_no_bank_deposit_or_float_step(): void
    {
        $this->actingAs($this->attendant)->get(route('admin.z-readings.create'))
            ->assertOk()
            ->assertSee('Cash to take (all of it)')
            ->assertDontSee('Step 5')
            ->assertDontSee('float_for_tomorrow')
            ->assertDontSee('deposit_slip_amount');
    }

    public function test_next_day_opens_with_the_actual_values_of_this_z(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload(['actual_gcash_amount' => 4300, 'remarks' => 'GCash over']))
            ->assertSessionHasNoErrors();

        $this->travelTo('2026-11-07 08:00:00');
        $this->actingAs($this->attendant)->get(route('admin.z-readings.create', ['business_date' => '2026-11-07']))
            ->assertOk()
            ->assertSeeInOrder(['Balance at last Z-Reading', '₱4,300.00'])
            ->assertDontSee('Bag from Nov 06 closing')
            ->assertSee('Titan 15 kg');
    }

    public function test_machine_counts_fill_in_from_the_job_orders_and_can_be_corrected(): void
    {
        $this->wash(machine: 1);

        $this->actingAs($this->attendant)->get(route('admin.z-readings.create', ['business_date' => self::DATE]))
            ->assertOk()
            ->assertSee('\\u0022count\\u0022:1,\\u0022auto\\u0022:true,\\u0022system\\u0022:1', false)
            ->assertSee('\\u0022count\\u0022:0,\\u0022auto\\u0022:true,\\u0022system\\u0022:0', false)
            ->assertDontSee('[beginning]')
            ->assertDontSee('[ending]');

        // Nothing typed for the machines: they equal the job orders.
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors();
        $row = $this->z()->machine_counters[1]['wash'];
        $this->assertSame([1, 1, 'matched'], [$row['total'], $row['system_cycles'], $row['reconciliation_status']]);
        $this->assertSame(0, $this->z()->machinesOff());

        // An admin corrects the count; the corrected number is what the page shows next time.
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload([
            'machine_counters' => [1 => ['wash' => ['count' => 2, 'non_job_cycles' => ['tub_cleaning' => 1]]]], 'edit_reason' => 'Tub cleaning',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('explained', $this->z()->machine_counters[1]['wash']['reconciliation_status']);
        $this->actingAs($this->admin)->get(route('admin.z-readings.create', ['business_date' => self::DATE]))
            ->assertSee('\\u0022count\\u0022:2,\\u0022auto\\u0022:false,\\u0022system\\u0022:1', false);
    }

    public function test_a_count_not_typed_over_follows_cycles_started_while_the_page_was_open(): void
    {
        $this->wash(machine: 1);
        $this->wash(machine: 2);
        // The page opened before these two washes: 0 was shown for both. Machine 2 was typed over.
        $payload = $this->payload(['machine_counters' => [
            1 => ['wash' => ['count' => 0, 'auto' => 1]],
            2 => ['wash' => ['count' => 0, 'auto' => 0]],
        ]]);

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $payload)->assertSessionHasNoErrors();

        $counters = $this->z()->machine_counters;
        $this->assertSame([1, 'matched'], [$counters[1]['wash']['total'], $counters[1]['wash']['reconciliation_status']]);
        $this->assertSame([0, 'counter_low'], [$counters[2]['wash']['total'], $counters[2]['wash']['reconciliation_status']]);
    }

    public function test_every_cycle_is_in_exactly_one_z_reading_even_after_closing(): void
    {
        $this->wash(machine: 1); // 10:00 on Nov 06
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors(); // closed 18:00
        $this->wash(machine: 1, at: self::DATE.' 19:30:00');
        $this->travelTo('2026-11-07 18:00:00');
        $this->wash(machine: 1, at: '2026-11-07 09:00:00');

        // Reopening or editing Nov 06 keeps its own count.
        $this->actingAs($this->admin)->get(route('admin.z-readings.create', ['business_date' => self::DATE]))
            ->assertSee('\\u0022count\\u0022:1,\\u0022auto\\u0022:true,\\u0022system\\u0022:1', false);

        $this->openShop('2026-11-07', 1814, 1814, 0);
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload([
            'business_date' => '2026-11-07', 'cash_count' => ['1' => 1814],
        ]))->assertSessionHasNoErrors();

        $next = ZReading::query()->whereDate('business_date', '2026-11-07')->sole();
        $this->assertSame(1, $this->z()->machine_counters[1]['wash']['total']);
        $this->assertSame(2, $next->machine_counters[1]['wash']['total']); // 19:30 last night + 09:00 today
        $this->assertSame(3, CycleRecord::query()->count());
    }

    public function test_a_day_closed_the_next_morning_counts_its_whole_day_once(): void
    {
        $this->wash(machine: 1, at: self::DATE.' 21:00:00');
        $this->travelTo('2026-11-07 08:00:00');
        $this->wash(machine: 1, at: '2026-11-07 07:30:00');

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(1, $this->z()->machine_counters[1]['wash']['total']);

        $this->travelTo('2026-11-07 18:00:00');
        $this->openShop('2026-11-07', 1814, 1814, 0);
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload([
            'business_date' => '2026-11-07', 'cash_count' => ['1' => 1814],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, ZReading::query()->whereDate('business_date', '2026-11-07')->sole()->machine_counters[1]['wash']['total']);
    }

    public function test_it_records_whether_the_machines_were_checked_without_blocking(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertFalse($this->z()->machines_checked);
        $this->get(route('admin.z-readings.index'))->assertSee('Not checked on machines');

        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload(['machines_checked' => 1, 'edit_reason' => 'Checked']))->assertSessionHasNoErrors();
        $this->assertTrue($this->z()->machines_checked);
        $this->get(route('admin.z-readings.index'))->assertSee('Checked on machines')->assertDontSee('Not checked on machines');
        $this->get(route('admin.z-readings.pdf', $this->z()))->assertOk();
    }

    public function test_a_machine_with_fewer_cycles_can_be_explained_with_a_reason(): void
    {
        $this->wash(machine: 2);
        $payload = $this->payload(['machine_counters' => [2 => ['wash' => ['count' => 0, 'fault' => 'counter_not_working']]]]);

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $payload)->assertSessionHasNoErrors();

        $row = $this->z()->machine_counters[2]['wash'];
        $this->assertSame('explained', $row['reconciliation_status']);
        $this->assertSame('counter_not_working', $row['fault']);
        $this->assertSame(0, $row['unexplained_cycles']);

        $this->actingAs($this->admin)->get(route('admin.z-readings.pdf', $this->z()))->assertOk();
    }

    public function test_saved_z_is_locked_for_staff_and_admin_edit_recalculates_later_openings(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasErrors('locked');

        $this->travelTo('2026-11-07 18:00:00');
        $this->openShop('2026-11-07', 1814, 1814, 0);
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload([
            'business_date' => '2026-11-07', 'cash_count' => ['1' => 1814], 'actual_gcash_amount' => 4253,
        ]))->assertSessionHasNoErrors();
        $next = ZReading::query()->whereDate('business_date', '2026-11-07')->sole();
        $this->assertSame('balanced', $next->status);

        $edit = $this->payload(['actual_gcash_amount' => 4300, 'remarks' => 'Wallet re-checked']);
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $edit)->assertSessionHasErrors('edit_reason');
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $edit + ['edit_reason' => 'Typo in the GCash balance'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, $next->reading_number));

        $next->refresh();
        $this->assertSame('4300.00', $next->gcash_opening);
        $this->assertSame('-47.00', $next->gcash_diff);
        $this->assertSame('with_over_short', $next->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'z_reading_edited', 'subject_id' => $this->z()->id]);
    }

    public function test_a_missed_day_blocks_staff_until_it_is_closed(): void
    {
        $this->travelTo('2026-11-07 18:00:00');
        $this->openShop('2026-11-07', 136, 136, 1600);

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload(['business_date' => '2026-11-07']))
            ->assertSessionHasErrors('missed_day');
    }

    public function test_attendant_never_sees_a_bank_balance(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors();

        $this->actingAs($this->attendant)->get(route('admin.z-readings.create'))
            ->assertOk()
            ->assertDontSee('Expected Bank')
            ->assertDontSee('Bank Balance')
            ->assertDontSee('actual_bank_amount')
            ->assertSee('Only an admin can change it');
        $this->actingAs($this->attendant)->get(route('admin.petty-cash.index'))->assertOk()->assertDontSee('Expected Bank');
        $this->actingAs($this->attendant)->get(route('admin.z-readings.pdf', $this->z()))->assertOk();
    }

    public function test_first_z_after_go_live_needs_an_admin_to_set_the_gcash_balance(): void
    {
        ZReading::query()->where('reading_number', 'ZR-NOV05')->update(['status' => null]);

        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasErrors('setup');
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasErrors('gcash_opening');
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload(['gcash_opening' => 4000]))->assertSessionHasNoErrors();
        $this->assertSame('0.00', $this->z()->gcash_diff);
    }

    public function test_saving_a_missed_earlier_day_recalculates_the_later_z(): void
    {
        $this->travelTo('2026-11-07 18:00:00');
        $this->openShop('2026-11-07', 136, 1950, 1600);
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload([
            'business_date' => '2026-11-07', 'cash_count' => ['1' => 1950], 'actual_gcash_amount' => 4253, 'remarks' => 'Nov 06 was missed',
        ]))->assertSessionHasNoErrors();
        $later = ZReading::query()->whereDate('business_date', '2026-11-07')->sole();
        $this->assertSame('4000.00', $later->gcash_opening);

        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload(['actual_gcash_amount' => 4253]))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, $later->reading_number));
        $this->assertSame('4253.00', $later->fresh()->gcash_opening);
    }

    public function test_admin_edit_keeps_who_closed_the_day(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload(['edit_reason' => 'Recount']))->assertSessionHasNoErrors();

        $this->assertSame($this->attendant->id, $this->z()->closed_by);
    }

    public function test_admin_can_correct_a_z_saved_before_shop_cash_existed(): void
    {
        CashOpening::query()->delete();
        ZReading::query()->create(['branch_id' => $this->branch->id, 'reading_number' => 'ZR-NOV06', 'business_date' => self::DATE, 'signature_name' => 'x']);

        $this->actingAs($this->admin)->post(route('admin.z-readings.store'), $this->payload([
            'edit_reason' => 'Fix old record', 'cash_count' => ['1' => 1678], 'remarks' => 'No float that day',
        ]))->assertSessionHasNoErrors();
    }

    public function test_empty_cash_count_is_rejected(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload(['cash_count' => [], 'remarks' => 'x']))
            ->assertSessionHasErrors('cash_count');
        $this->assertSame(0, ZReading::query()->whereDate('business_date', self::DATE)->count());
    }

    public function test_orders_charged_to_an_account_still_add_up_in_step_1(): void
    {
        $this->sale(self::DATE, 'JO-PO-1', 500, 'po');

        $this->actingAs($this->attendant)->get(route('admin.z-readings.create'))
            ->assertOk()
            ->assertSee('Charged to account (PO / monthly)')
            ->assertDontSee('Likely reason');
    }

    public function test_orders_paid_on_a_later_day_or_at_another_branch_still_add_up(): void
    {
        $this->sale(self::DATE, 'JO-LATER-1', 800, 'cash');
        $this->sale(self::DATE, 'JO-OTHER-1', 300, 'cash');
        $other = Branch::query()->create(['name' => 'Other Branch', 'code' => 'OTH', 'is_active' => true]);
        // Dropped off today, paid at pickup two days later: still unpaid at this closing.
        Payment::query()->where('payment_number', 'PAY-JO-LATER-1')->update(['paid_at' => Carbon::parse(self::DATE)->addDays(2)->setTime(9, 0)]);
        Payment::query()->where('payment_number', 'PAY-JO-OTHER-1')->update(['collected_branch_id' => $other->id]);

        $this->actingAs($this->attendant)->get(route('admin.z-readings.create'))
            ->assertOk()
            ->assertSee('paid later')
            ->assertSee('Paid before / at another branch')
            ->assertDontSee('Likely reason');
    }

    public function test_an_order_marked_paid_with_no_payment_is_named(): void
    {
        $this->sale(self::DATE, 'JO-NOPAY-1', 200, 'cash');
        Payment::query()->where('payment_number', 'PAY-JO-NOPAY-1')->delete();

        $this->actingAs($this->attendant)->get(route('admin.z-readings.create'))
            ->assertOk()
            ->assertSee('is missing')
            ->assertSee('JO-NOPAY-1')
            ->assertSee('Marked paid, but no payment was recorded');
    }

    public function test_summary_pdf_shows_closing_totals_without_inventory(): void
    {
        $this->actingAs($this->attendant)->post(route('admin.z-readings.store'), $this->payload(['cash_count' => ['1' => 1764]]))->assertSessionHasNoErrors();

        $data = null;
        \Illuminate\Support\Facades\View::creator('admin.z-readings.summary-pdf', function ($view) use (&$data) {
            $data ??= $view->getData();
        });

        $this->actingAs($this->attendant)->get(route('admin.z-readings.summary-pdf', $this->z()))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $html = view('admin.z-readings.summary-pdf', $data)->render();
        $this->assertStringContainsString('Z-READING SUMMARY', $html);
        $this->assertStringContainsString('Kabankalan City', $html);
        $this->assertStringContainsString('Cash short 50.00', $html);
        $this->assertStringContainsString('1,931.00', $html); // gross sales
        $this->assertStringContainsString('JO-0412', $html);
        $this->assertStringContainsString('Cash taken at closing', $html);
        $this->assertStringNotContainsString('Slip #', $html);
        $this->assertStringNotContainsString('Deposit bag sealed', $html);
        $this->assertStringNotContainsString('Inventory', $html);
        $this->assertStringNotContainsString('Records changed after closing', $html);

        $this->actingAs($this->admin)->get(route('admin.z-readings.index'))->assertSee(route('admin.z-readings.summary-pdf', $this->z()));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'business_date' => self::DATE,
            'cash_count' => ['1' => 1814],
            'actual_gcash_amount' => 4253,
        ], $overrides, ['branch_id' => $this->branch->id]);
    }

    private function wash(int $machine, string $at = self::DATE.' 10:00:00'): void
    {
        CycleRecord::query()->create([
            'job_order_id' => $this->order->id, 'user_id' => $this->admin->id, 'cycle_type' => 'wash',
            'machine_number' => $machine, 'cycle_number' => 1, 'started_at' => $at, 'ended_at' => $at,
        ]);
    }

    private function z(): ZReading
    {
        return ZReading::query()->whereDate('business_date', self::DATE)->sole();
    }

    private function openShop(string $date, float $expected, float $counted, float $bag): void
    {
        CashOpening::query()->create([
            'branch_id' => $this->branch->id, 'business_date' => $date, 'expected_float' => $expected, 'bag_due' => $bag,
            'denominations' => ['1' => (int) $counted], 'counted_amount' => $counted, 'difference' => $counted - $expected,
            'opened_by' => $this->attendant->id, 'opened_at' => now(),
        ]);
    }

    private function sale(string $date, string $number, float $amount, string $type): JobOrder
    {
        $customer = Customer::query()->create(['branch_id' => $this->branch->id, 'name' => 'Walk-in '.$number, 'billing_type' => 'regular', 'is_active' => true]);
        $order = JobOrder::query()->create([
            'branch_id' => $this->branch->id, 'customer_id' => $customer->id, 'created_by' => $this->admin->id,
            'job_order_number' => $number, 'status' => 'completed', 'subtotal' => $amount, 'discount' => 0, 'tax' => 0,
            'total' => $amount, 'paid_amount' => $amount, 'balance' => 0,
        ]);
        Payment::query()->create([
            'branch_id' => $this->branch->id, 'collected_branch_id' => $this->branch->id, 'job_order_id' => $order->id,
            'customer_id' => $customer->id, 'received_by' => $this->admin->id, 'payment_number' => 'PAY-'.$number,
            'payment_type' => $type, 'amount' => $amount, 'paid_at' => $date.' 10:00:00',
        ]);

        return $order;
    }
}
