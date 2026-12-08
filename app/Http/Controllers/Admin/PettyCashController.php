<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceEmployee;
use App\Models\Branch;
use App\Models\BranchExpense;
use App\Models\CashOpening;
use App\Models\MoneyMovement;
use App\Support\Activity;
use App\Support\ExpenseReceipt;
use App\Support\ShopCash;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Shop Cash (was Petty Cash): starting-money count, owner in/out, drawer-expense confirmations. */
class PettyCashController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'movement_date' => ['nullable', 'date'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);
        $user = $request->user();
        $canChooseBranch = $user->canManageAllBranches();
        $businessDate = $request->date('movement_date')?->toDateString() ?: today()->toDateString();

        $branches = Branch::query()
            ->where('is_active', true)
            ->when(! $canChooseBranch, fn ($query) => $query->whereKey($user->branch_id))
            ->orderBy('name')
            ->get();

        $branchId = $canChooseBranch
            ? ($request->integer('branch_id') ?: $branches->first()?->id)
            : $user->branch_id;

        abort_unless($branchId, 403);

        $branch = $branches->firstWhere('id', $branchId) ?: Branch::query()->findOrFail($branchId);
        if (! $canChooseBranch) {
            abort_unless((int) $user->branch_id === (int) $branch->id, 403);
        }

        $day = ShopCash::day((int) $branch->id, $businessDate);

        return view('admin.petty-cash.index', [
            'branch' => $branch,
            'branches' => $branches,
            'businessDate' => $businessDate,
            'canChooseBranch' => $canChooseBranch,
            'day' => $day,
            'lines' => $this->drawerLines((int) $branch->id, $businessDate, $day, $user->isAdmin()),
            'locked' => $day['z_reading'] && ! $user->isAdmin(),
            'denominations' => CashOpening::DENOMINATIONS,
            'categories' => ExpenseController::CATEGORIES,
            'employees' => AttendanceEmployee::query()
                ->with(['branch:id,name', 'user:id,monthly_salary'])
                ->where('status', 'active')
                ->where('branch_id', $branch->id)
                ->orderBy('first_name')
                ->orderBy('last_name')
                ->get(),
        ]);
    }

    public function open(Request $request)
    {
        $user = $request->user();
        [$branchId, $date] = $this->target($request);
        $validated = $request->validate([
            'denominations' => ['required', 'array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $day = ShopCash::day($branchId, $date);
        $this->guardClosed($request, $day);
        if ($day['opening']) {
            throw ValidationException::withMessages(['opening' => 'The shop is already open for this date.']);
        }

        // All cash is taken at closing, so each day starts with the starting money counted now.
        $counts = collect(CashOpening::DENOMINATIONS)
            ->mapWithKeys(fn ($value) => [$value => (int) ($validated['denominations'][$value] ?? 0)])
            ->all();
        $counted = round(collect($counts)->map(fn ($qty, $value) => $qty * (int) $value)->sum(), 2);
        $note = trim((string) ($validated['reason'] ?? ''));

        try {
            $opening = CashOpening::query()->create([
            'branch_id' => $branchId,
            'business_date' => $date,
            'denominations' => $counts,
            'counted_amount' => $counted,
            'reason' => $note ?: null,
            'opened_by' => $user->id,
            'opened_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['opening' => 'The shop is already open for this date.']);
        }

        Activity::log($request, 'cash_opening_confirmed', $opening, ['counted' => $counted], $branchId);

        return $this->backToDay($branchId, $date, 'Shop opened.');
    }

    public function reopen(Request $request, CashOpening $cashOpening)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $branchId = (int) $cashOpening->branch_id;
        $date = $cashOpening->business_date->toDateString();
        $day = ShopCash::day($branchId, $date);
        // The super admin may remove an opening at any time; an admin only before cash moved or the day closed.
        if (! $request->user()->isSuperAdmin()) {
            if ($day['z_reading']) {
                throw ValidationException::withMessages(['opening' => 'The Z-Reading for this day is saved. The opening can no longer be removed.']);
            }
            if (MoneyMovement::query()->where('branch_id', $branchId)->whereDate('movement_date', $date)->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages(['opening' => 'Void this day\'s cash movements first, then count the starting money again.']);
            }
        }

        Activity::log($request, 'cash_opening_reopened', $cashOpening, ['before' => $cashOpening->only(['counted_amount', 'reason', 'opened_by'])], $branchId);
        $cashOpening->delete();

        return $this->backToDay($branchId, $date, 'Opening removed. Count the starting money again.');
    }

    public function store(Request $request)
    {
        $user = $request->user();
        [$branchId, $date] = $this->target($request);
        $type = $request->input('type');
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(MoneyMovement::TYPES))],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'person_name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'type.in' => 'Choose Owner took cash or Owner added cash.',
            'person_name.required' => 'Enter who took or gave the cash.',
        ]);

        $day = $this->openDay($request, $branchId, $date);
        $amount = round((float) $validated['amount'], 2);
        $this->guardDrawer($type === 'owner_out' ? $amount : 0.0, $day);

        $movement = MoneyMovement::query()->create([
            'branch_id' => $branchId,
            'recorded_by' => $user->id,
            'movement_date' => $date,
            'type' => $type,
            'direction' => MoneyMovement::TYPES[$type]['direction'],
            'amount' => $amount,
            'person_name' => $validated['person_name'],
            'description' => $validated['description'] ?? null,
        ]);

        Activity::log($request, 'shop_cash_movement', $movement, $movement->only(['type', 'amount', 'person_name']), $branchId);

        return $this->backToDay($branchId, $date, MoneyMovement::TYPES[$type]['label'].' saved.');
    }

    public function photo(Request $request, MoneyMovement $moneyMovement)
    {
        $this->authorizeBranch($request, (int) $moneyMovement->branch_id);
        abort_unless(ExpenseReceipt::exists($moneyMovement->photo_path), 404);

        return ExpenseReceipt::response($moneyMovement->photo_path);
    }

    /** No silent edits: an admin voids with a reason, and the line stays visible. */
    public function destroy(Request $request, MoneyMovement $moneyMovement)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate(['void_reason' => ['required', 'string', 'max:255']]);
        abort_if($moneyMovement->voided_at !== null, 422, 'This line is already voided.');

        $moneyMovement->update([
            'voided_at' => now(),
            'voided_by' => $request->user()->id,
            'void_reason' => $validated['void_reason'],
        ]);
        Activity::log($request, 'shop_cash_movement_voided', $moneyMovement, ['reason' => $validated['void_reason']], (int) $moneyMovement->branch_id);

        return $this->backToDay((int) $moneyMovement->branch_id, $moneyMovement->movement_date->toDateString(), 'Line voided.');
    }

    /** Super admin only: removes a line for good (a mistake or a voided line), unlike Void which keeps it visible. */
    public function forceDestroy(Request $request, MoneyMovement $moneyMovement)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $branchId = (int) $moneyMovement->branch_id;
        $date = $moneyMovement->movement_date->toDateString();

        Activity::log($request, 'shop_cash_movement_deleted', $moneyMovement, [
            'before' => $moneyMovement->only(['type', 'amount', 'person_name', 'description', 'voided_at', 'void_reason']),
        ], $branchId);
        $moneyMovement->delete();
        ExpenseReceipt::delete($moneyMovement->photo_path);

        return $this->backToDay($branchId, $date, 'Line deleted.');
    }

    public function confirmExpense(Request $request, BranchExpense $expense)
    {
        $day = $this->pendingExpenseDay($request, $expense);
        $this->guardDrawer((float) $expense->drawer_amount, $day);

        $expense->update(['drawer_status' => 'confirmed', 'confirmed_by' => $request->user()->id, 'confirmed_at' => now()]);
        Activity::log($request, 'expense_drawer_confirmed', $expense, ['drawer_amount' => $expense->drawer_amount], (int) $expense->branch_id);

        return $this->backToDay((int) $expense->branch_id, $expense->expense_date->toDateString(), 'Expense confirmed.');
    }

    public function disputeExpense(Request $request, BranchExpense $expense)
    {
        $validated = $request->validate(['dispute_note' => ['nullable', 'string', 'max:255']]);
        $this->pendingExpenseDay($request, $expense);

        $expense->update([
            'drawer_status' => 'disputed',
            'confirmed_by' => $request->user()->id,
            'confirmed_at' => now(),
            'dispute_note' => $validated['dispute_note'] ?? null,
        ]);
        ShopCash::alert($request, $expense, (int) $expense->branch_id, sprintf(
            'Expense "%s" (%s drawer cash) on %s was marked NOT from the drawer by %s.',
            $expense->title,
            ShopCash::money($expense->drawer_amount),
            $expense->expense_date->toDateString(),
            $request->user()->name
        ));

        return $this->backToDay((int) $expense->branch_id, $expense->expense_date->toDateString(), 'Expense marked as not from this drawer.');
    }

    private function pendingExpenseDay(Request $request, BranchExpense $expense): array
    {
        $this->authorizeBranch($request, (int) $expense->branch_id);
        abort_unless($expense->drawer_status === 'pending', 422, 'This expense is not waiting for confirmation.');

        return $this->openDay($request, (int) $expense->branch_id, $expense->expense_date->toDateString());
    }

    /** Every movement needs the opening count first, and a saved Z locks the date for staff. */
    private function openDay(Request $request, int $branchId, string $date): array
    {
        $day = ShopCash::day($branchId, $date);
        $this->guardClosed($request, $day);
        if (! $day['opening']) {
            throw ValidationException::withMessages(['opening' => 'Open the shop first: count the starting money in Step 1.']);
        }

        return $day;
    }

    private function guardClosed(Request $request, array $day): void
    {
        // shortcut: an admin may still record after the Z is saved; the Z must then be re-saved to pick it up.
        if ($day['z_reading'] && ! $request->user()->isAdmin()) {
            throw ValidationException::withMessages(['opening' => 'Tonight\'s Z-Reading is already saved. Ask the admin to record late changes.']);
        }
    }

    private function guardDrawer(float $fromDrawer, array $day): void
    {
        if ($fromDrawer > $day['should_be']) {
            throw ValidationException::withMessages(['amount' => 'That is more than the cash in the drawer ('.ShopCash::money($day['should_be']).'). Check the amount.']);
        }
    }

    private function target(Request $request): array
    {
        $user = $request->user();
        $validated = $request->validate([
            'branch_id' => [$user->canManageAllBranches() ? 'required' : 'nullable', 'integer', 'exists:branches,id'],
            'movement_date' => ['required', 'date'],
        ]);
        $branchId = $user->canManageAllBranches() ? (int) $validated['branch_id'] : (int) $user->branch_id;
        abort_unless($branchId, 403);

        return [$branchId, Carbon::parse($validated['movement_date'])->toDateString()];
    }

    private function authorizeBranch(Request $request, int $branchId): void
    {
        if (! $request->user()->canManageAllBranches()) {
            abort_unless((int) $request->user()->branch_id === $branchId, 403);
        }
    }

    private function backToDay(int $branchId, string $date, string $message)
    {
        return redirect()
            ->route('admin.petty-cash.index', ['branch_id' => $branchId, 'movement_date' => $date])
            ->with('success', $message);
    }

    /** Today's drawer list with a running balance; bank-paid expenses never reach staff. */
    private function drawerLines(int $branchId, string $date, array $day, bool $isAdmin): array
    {
        $lines = [];
        if ($day['opening']) {
            $lines[] = [
                'time' => $day['opening']->opened_at->format('g:i A'),
                'what' => 'Starting money (counted)',
                'note' => $day['opening']->reason,
                'by' => $day['opening']->opener?->name,
                'amount' => (float) $day['opening']->counted_amount,
                'system' => true,
                'tone' => null,
            ];
        }
        $lines[] = ['time' => 'All day', 'what' => 'Customer cash payments', 'note' => 'Added automatically from POS payments', 'by' => 'System', 'amount' => $day['cash_payments'], 'system' => true, 'tone' => null];

        $movements = MoneyMovement::query()->with('recorder:id,name')
            ->where('branch_id', $branchId)->whereDate('movement_date', $date)->get()
            ->map(fn (MoneyMovement $movement) => [
                'at' => $movement->created_at,
                'what' => $movement->type_label,
                'note' => $movement->voided_at
                    ? 'VOIDED: '.$movement->void_reason
                    : collect([
                        $movement->person_name,
                        $movement->reference_no,
                        $movement->description,
                    ])->filter()->implode(' · '),
                'by' => $movement->recorder?->name ?? 'System',
                'amount' => $movement->drawerEffect(),
                'system' => false,
                'tone' => $movement->voided_at ? 'void' : null,
                'movement' => $movement,
            ]);

        $expenses = BranchExpense::query()->with('creator:id,name')
            ->where('branch_id', $branchId)->whereDate('expense_date', $date)
            ->when(! $isAdmin, fn ($query) => $query->where('bank_amount', 0))
            ->get()
            ->map(fn (BranchExpense $expense) => [
                'at' => $expense->created_at,
                'what' => \App\Support\StatusBadge::label($expense->category).' · '.$expense->title,
                'note' => match ($expense->drawer_status) {
                    'pending' => 'From Expenses · waiting for confirmation',
                    'disputed' => 'Disputed: not from this drawer'.($expense->dispute_note ? ' · '.$expense->dispute_note : ''),
                    'none' => 'From Expenses · not drawer',
                    default => 'From Expenses · drawer cash',
                },
                'by' => $expense->creator?->name,
                'amount' => $expense->drawerEffect(),
                'system' => true,
                'tone' => $expense->drawer_status === 'disputed' ? 'disputed' : null,
                'expense' => $expense,
            ]);

        $running = 0.0;
        $timed = $movements->concat($expenses)->sortBy('at')->map(function ($line) {
            $line['time'] = $line['at']?->format('g:i A');
            unset($line['at']);

            return $line;
        });

        return collect($lines)->concat($timed)->map(function ($line) use (&$running) {
            $running = round($running + $line['amount'], 2);

            return $line + ['after' => $running];
        })->values()->all();
    }
}
