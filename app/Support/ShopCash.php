<?php

namespace App\Support;

use App\Models\BranchExpense;
use App\Models\CashOpening;
use App\Models\ZReading;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * One branch's cash drawer for one business date: what Shop Cash shows and Z-Reading Step 3 uses.
 * The day starts with the starting money counted at opening; at closing all the cash is taken.
 */
class ShopCash
{
    public static function day(int $branchId, string $date): array
    {
        $money = FinancialReconciliation::forPeriod($branchId, $date, $date);
        $opening = CashOpening::query()->with('opener:id,name')
            ->where('branch_id', $branchId)->whereDate('business_date', $date)->first();
        $zReading = ZReading::query()->where('branch_id', $branchId)->whereDate('business_date', $date)->first();
        $pending = BranchExpense::query()->with('creator:id,name')
            ->where('branch_id', $branchId)->whereDate('expense_date', $date)
            ->where('drawer_status', 'pending')->orderBy('id')->get();

        return [
            'opening' => $opening,
            'opening_float' => $money['opening_float'],
            'cash_payments' => $money['cash_collections'],
            'owner_added' => $money['cash_in'],
            'drawer_expenses' => $money['store_cash_expenses'],
            'owner_took' => $money['owner_took'],
            'should_be' => $money['expected_cash_drawer'],
            'other_expenses' => round($money['store_gcash_expenses'] + $money['owner_paid_expenses'], 2),
            'pending' => $pending,
            'z_reading' => $zReading,
        ];
    }

    public static function money(float|string|null $amount): string
    {
        return '₱'.number_format((float) $amount, 2);
    }

    /** Owner alert: shown on the dashboard for owner/admin. */
    public static function alert(Request $request, Model $subject, int $branchId, string $message): void
    {
        Activity::log($request, 'shop_cash_alert', $subject, ['message' => $message], $branchId);
    }
}
