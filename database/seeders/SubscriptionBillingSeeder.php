<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\SystemTrialSetting;
use App\Services\SubscriptionBillingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * The system's own subscription, as quoted to the client (EAJ-2026-013).
 *
 * ₱4,499 a month for one branch, due on the 17th starting December 17, 2026,
 * with a free trial until the day before. Additional branches are quoted
 * separately, so only the first branch is priced and billed; set the others on
 * the Billing screen.
 *
 * Safe to run again: a price, trial or bill already there is never touched.
 */
class SubscriptionBillingSeeder extends Seeder
{
    public const MONTHLY_PRICE = 4499.00;

    public const TRIAL_START = '2026-11-30';

    public const FIRST_DUE_DATE = '2026-12-17';

    public function run(SubscriptionBillingService $billing): void
    {
        $firstDue = Carbon::parse(self::FIRST_DUE_DATE)->startOfDay();

        $trial = SystemTrialSetting::current();
        if ($trial->trial_start_date === null && $trial->trial_end_date === null) {
            $trial->fill([
                'trial_enabled' => true,
                'trial_start_date' => self::TRIAL_START,
                'trial_end_date' => $firstDue->copy()->subDay()->toDateString(),
                'trial_remarks' => 'Free until the first bill, due '.$firstDue->format('M d, Y').'.',
            ]);
            $trial->trial_status = $trial->computedStatus();
            $trial->save();
        }

        $branch = Branch::query()->where('is_active', true)->orderBy('id')->first();

        if (! $branch) {
            return;
        }

        if ($branch->subscription_price === null) {
            $branch->forceFill(['subscription_price' => self::MONTHLY_PRICE])->save();
        }

        // Made here, not at the first login, so the due date stays the 17th. A
        // database seeded after this cycle is over must not start out locked.
        if (! $branch->billingRecords()->exists() && now()->lte($billing->periodEnd($firstDue)->endOfDay())) {
            $billing->createRecord($branch, $firstDue, (float) $branch->subscription_price);
        }
    }
}
