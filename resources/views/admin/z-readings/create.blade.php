@extends('layouts.app')

@section('page_title', 'Z-Reading')

@section('content')
@php
    $shopCash = $summary['shop_cash'];
    $sales = $closing['sales'];
    $peso = fn ($value) => \App\Support\ShopCash::money($value);
    $readOnly = $reading && ! $isAdmin;
    $editing = $reading && $isAdmin;
    $gates = array_values(array_filter([
        $shopCash['opening'] ? null : 'The Shop Cash opening count for this date is not confirmed yet.',
        $shopCash['pending']->isNotEmpty() ? $shopCash['pending']->count().' drawer expense(s) still wait for confirmation in Shop Cash.' : null,
        $closing['first'] && ! $isAdmin ? 'This is the first Z-Reading of this branch with the new screen. An admin must do it once to set the GCash starting balance.' : null,
        $closing['missed_date'] && ! $isAdmin ? 'No Z-Reading was saved for '.\Illuminate\Support\Carbon::parse($closing['missed_date'])->format('M d, Y').'. Close that day first, or ask an admin.' : null,
    ]));
    $cashCount = old('cash_count', $reading?->cash_count ?? []);
    $state = [
        'counts' => collect($denominations)->mapWithKeys(fn ($label, $value) => [$value => ($cashCount[$value] ?? '') === '' ? '' : (int) $cashCount[$value]])->all(),
        'shouldBe' => $closing['should_be'],
        'first' => $closing['first'],
        'gcashOpening' => $closing['first'] ? old('gcash_opening', $reading?->gcash_opening ?? '') : $closing['gcash_opening'],
        'gcashPayments' => $closing['gcash_payments'],
        'gcashExpenses' => $closing['gcash_expenses'],
        'gcashFunding' => $closing['gcash_funding'],
        'gcashRepayments' => $closing['gcash_repayments'],
        'actualGcash' => old('actual_gcash_amount', $reading?->actual_gcash_amount ?? ''),
        'transfer' => (bool) old('gcash_transfer', (float) $reading?->gcash_transfer_amount > 0),
        'transferAmount' => old('gcash_transfer_amount', $reading?->gcash_transfer_amount ?? ''),
        'transferFee' => old('gcash_transfer_fee', $reading && (float) $reading->gcash_transfer_fee > 0 ? $reading->gcash_transfer_fee : ''),
        'transferRef' => old('gcash_transfer_ref', $reading?->gcash_transfer_ref ?? ''),
        'bagDue' => $closing['bag_due'],
        'carried' => (bool) old('deposit_carried_over', $reading?->deposit_carried_over ?? false),
        'slipAmount' => old('deposit_slip_amount', $reading?->deposit_slip_amount ?? ($closing['bag_deposited'] > 0 ? $closing['bag_deposited'] : '')),
        'slipRef' => old('deposit_slip_ref', $reading?->deposit_slip_ref ?? $closing['bag_refs']),
        'floatForTomorrow' => old('float_for_tomorrow', $reading?->float_for_tomorrow ?? ''),
        'remarks' => old('remarks', $reading?->remarks ?? ''),
        'editReason' => old('edit_reason', ''),
        'editing' => (bool) $editing,
        'missed' => (bool) $closing['missed_date'],
        'blocked' => $gates !== [] || $readOnly,
        'salesMatch' => $sales['matches'],
        'machines' => $machines,
        'machinesChecked' => (bool) old('machines_checked', $reading?->machines_checked ?? false),
        'extraReasons' => array_keys($nonJobCycleReasons),
        'faultReasons' => array_keys($counterFaultReasons),
    ];
    $chip = [
        'green' => 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
        'grey' => 'border-gray-200 bg-gray-50 text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300',
        'red' => 'border-red-200 bg-red-50 text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300',
    ];
    $input = 'h-10 w-full rounded-md border border-border bg-white px-2.5 text-base font-semibold dark:border-gray-800 dark:bg-gray-950';
    $small = 'h-10 rounded-md border border-border bg-white px-2 text-sm font-semibold dark:border-gray-800 dark:bg-gray-900';
    $card = 'rounded-lg border border-border bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900';
    $line = 'flex justify-between gap-3 px-2.5 py-1';
@endphp

<script>
function zReading(state, chips) {
    return {
        ...state,
        open: { 2: true, 3: true, 4: true, 5: true },
        goTo(step) {
            if (step > 1) this.open[step] = true;
            this.$nextTick(() => document.getElementById('step-' + step).scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },
        // Enter goes to the next box, so a count is never saved by accident halfway.
        nextField(event) {
            if (event.target.tagName !== 'INPUT' || event.target.type === 'checkbox') return;
            event.preventDefault();
            const fields = [...event.currentTarget.querySelectorAll('input:not([type=hidden]):not([type=checkbox]), textarea, select')].filter(el => el.offsetParent !== null && ! el.disabled);
            const next = fields[fields.indexOf(event.target) + 1];
            if (next) { next.focus(); next.select?.(); }
        },
        money(value) {
            return '₱' + Number(value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },
        tone(name) { return chips[name]; },
        empty(value) { return value === '' || value === null || value === undefined; },
        balanced(diff) { return Math.abs(diff) < 0.005; },
        overShort(diff) {
            return (diff > 0 ? 'Over ' : 'Short ') + this.money(Math.abs(diff));
        },
        signed(n) { return n > 0 ? '+' + n : String(n); },
        field(row, name) { return `machine_counters[${row.machine}][${row.type}][${name}]`; },
        // An empty count means "same as the job orders".
        count(row) { return this.empty(row.count) ? row.system : Number(row.count); },
        diff(row) { return this.count(row) - row.system; },
        // The picked reason, if it belongs to this row's list (extra cycles vs. too few).
        rowReason(row) {
            return (this.diff(row) > 0 ? this.extraReasons : this.faultReasons).includes(row.reason) ? row.reason : '';
        },
        machineState(row) {
            const diff = this.diff(row);
            if (diff === 0) return { tone: 'green', text: 'Matches' };
            const reason = this.rowReason(row);
            if (reason && (diff < 0 || reason !== 'not_recorded' || String(row.jo_ref).trim()) && (reason !== 'other' || String(row.notes).trim())) return { tone: 'amber', text: 'Explained' };
            return { tone: 'red', text: Math.abs(diff) + (diff > 0 ? ' more' : ' fewer') + ' than job orders' };
        },
        machineNumbers() { return [...new Set(this.machines.map(row => row.machine))]; },
        machinePair(no) { return ['wash', 'dry'].map(type => this.machines.find(row => row.machine === no && row.type === type)).filter(Boolean); },
        machinesOff() { return this.machines.filter(row => this.machineState(row).tone === 'red').length; },
        totalsLine() {
            return ['wash', 'dry'].map(type => {
                const rows = this.machines.filter(row => row.type === type);
                return type.charAt(0).toUpperCase() + type.slice(1) + ': machines ' + rows.reduce((t, row) => t + this.count(row), 0) + ' · job orders ' + rows.reduce((t, row) => t + row.system, 0);
            }).join('   ');
        },
        actualCash() {
            return Object.entries(this.counts).reduce((total, [value, count]) => total + Number(value) * Number(count || 0), 0);
        },
        expectedGcash() {
            return Number(this.gcashOpening || 0) + this.gcashPayments + this.gcashFunding - this.gcashExpenses - this.gcashRepayments
                - (this.transfer ? Number(this.transferAmount || 0) + Number(this.transferFee || 0) : 0);
        },
        depositBag() {
            return this.actualCash() - Number(this.floatForTomorrow || 0) + (this.carried && this.bagDue > 0 ? this.bagDue : 0);
        },
        floatError() {
            if (this.empty(this.floatForTomorrow)) return '';
            if (Number(this.floatForTomorrow) < 0) return 'The float cannot be negative.';
            if (Number(this.floatForTomorrow) % 1 !== 0) return 'Leave a whole-peso float (no centavos).';
            if (Number(this.floatForTomorrow) > this.actualCash() + 0.004) return 'The float cannot be more than the cash counted (' + this.money(this.actualCash()) + ').';
            return '';
        },
        steps() {
            const machinesOff = this.machinesOff();
            const machines = this.machines.length === 0 ? { tone: 'green', text: 'No machines' }
                : machinesOff ? { tone: 'red', text: machinesOff + ' not matching' }
                : { tone: 'green', text: 'All machines OK' };

            const cashDiff = this.actualCash() - this.shouldBe;
            const counted = Object.values(this.counts).some(count => ! this.empty(count));
            const cash = ! counted ? { tone: 'grey', text: 'Enter cash count' }
                : this.balanced(cashDiff) ? { tone: 'green', text: 'Balanced' } : { tone: 'red', text: this.overShort(cashDiff) };

            const gcashDiff = Number(this.actualGcash || 0) - this.expectedGcash();
            const gcash = (this.first && this.empty(this.gcashOpening)) ? { tone: 'grey', text: 'Enter starting balance' }
                : this.empty(this.actualGcash) ? { tone: 'grey', text: 'Enter GCash balance' }
                : (this.transfer && (! Number(this.transferAmount) || ! String(this.transferRef).trim())) ? { tone: 'grey', text: 'Finish transfer details' }
                : this.balanced(gcashDiff) ? { tone: 'green', text: 'Balanced' } : { tone: 'red', text: this.overShort(gcashDiff) };

            const depositDiff = Number(this.slipAmount || 0) - this.bagDue;
            const deposit = this.bagDue <= 0 ? { tone: 'green', text: 'No bag to deposit' }
                : this.carried ? { tone: 'amber', text: 'Carried to tomorrow' }
                : this.empty(this.slipAmount) ? { tone: 'grey', text: 'Enter slip amount' }
                : ! String(this.slipRef).trim() ? { tone: 'grey', text: 'Add slip #' }
                : this.balanced(depositDiff) ? { tone: 'green', text: 'Deposited ' + this.money(this.slipAmount) } : { tone: 'red', text: 'Slip ' + (depositDiff > 0 ? 'over ' : 'short ') + this.money(Math.abs(depositDiff)) };

            return {
                sales: this.salesMatch ? { tone: 'green', text: 'Matches' } : { tone: 'red', text: 'Does not add up' },
                machines, cash, gcash, deposit,
                cashDiff, gcashDiff, depositDiff: this.bagDue > 0 && ! this.carried ? depositDiff : 0,
            };
        },
        stepList() {
            const steps = this.steps();
            return [
                { name: 'Sales', ...steps.sales },
                { name: 'Machines', ...steps.machines },
                { name: 'Cash drawer', ...steps.cash },
                { name: 'GCash', ...steps.gcash },
                { name: 'Bank deposit', ...steps.deposit },
            ];
        },
        off() {
            const steps = this.steps();
            return ! this.balanced(steps.cashDiff) || ! this.balanced(steps.gcashDiff) || ! this.balanced(steps.depositDiff);
        },
        stillNeeded() {
            const steps = this.steps();
            const needed = [];
            if (! Object.values(this.counts).some(count => ! this.empty(count))) needed.push('cash count');
            if (this.first && this.empty(this.gcashOpening)) needed.push('GCash starting balance');
            if (this.empty(this.actualGcash)) needed.push('GCash balance');
            if (steps.gcash.text === 'Finish transfer details') needed.push('GCash transfer details');
            if (steps.deposit.tone === 'grey') needed.push('deposit slip');
            if (this.empty(this.floatForTomorrow) || this.floatError()) needed.push("tomorrow's float");
            if (this.missed && ! String(this.remarks).trim()) needed.push('a remark for the missed day');
            if (this.editing && ! String(this.editReason).trim()) needed.push('a reason for the change');
            return needed;
        },
    };
}
</script>

<div x-data="zReading(@js($state), @js($chip))" class="space-y-3 {{ $readOnly ? '' : 'pb-28 sm:pb-20' }}">
    {{-- Header + steps --}}
    <div class="{{ $card }} p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <h1 class="text-lg font-semibold">Z-Reading — {{ \Illuminate\Support\Carbon::parse($businessDate)->format('D, M d, Y') }}</h1>
                <p class="text-xs text-muted">{{ $branch->name }} · Do the steps in order. You can still save when something does not match.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('admin.z-readings.create') }}" class="flex flex-wrap items-center gap-2">
                    @if($canChooseBranch && $branches->count() > 1)
                        <select name="branch_id" onchange="this.form.requestSubmit()" aria-label="Branch" class="h-9 rounded-md border border-border bg-white px-2 text-sm dark:border-gray-800 dark:bg-gray-950">
                            @foreach($branches as $optionBranch)
                                <option value="{{ $optionBranch->id }}" @selected((int) $branch->id === (int) $optionBranch->id)>{{ $optionBranch->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                    @endif
                    <input name="business_date" value="{{ $businessDate }}" type="date" aria-label="Date" class="h-9 rounded-md border border-border bg-white px-2 text-sm dark:border-gray-800 dark:bg-gray-950">
                    <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-3 text-sm font-medium text-white hover:opacity-90" aria-label="Open date">
                        <span data-lucide="search" class="h-4 w-4"></span>
                    </button>
                </form>
                <a href="{{ route('admin.z-readings.index', ['branch_id' => $branch->id, 'business_date' => $businessDate]) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-white px-3 text-sm font-medium hover:bg-smoke dark:border-gray-800 dark:bg-gray-950">
                    <span data-lucide="arrow-left" class="h-4 w-4"></span> Back
                </a>
                @if($reading)
                    <a href="{{ route('admin.z-readings.pdf', $reading) }}" target="_blank" class="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-white px-3 text-sm font-medium hover:bg-smoke dark:border-gray-800 dark:bg-gray-950">
                        <span data-lucide="file-text" class="h-4 w-4"></span> PDF
                    </a>
                @endif
            </div>
        </div>

        <nav class="mt-2 grid grid-cols-2 gap-1.5 sm:grid-cols-3 lg:grid-cols-5" aria-label="Steps">
            <template x-for="(step, index) in stepList()" :key="index">
                <button type="button" @click="goTo(index + 1)" class="min-w-0 rounded-md border px-2.5 py-1.5 text-left" :class="tone(step.tone)">
                    <span class="block truncate text-xs font-semibold" x-text="(index + 1) + ' ' + step.name"></span>
                    <span class="block truncate text-[11px]" x-text="step.text"></span>
                </button>
            </template>
        </nav>
    </div>

    @if($errors->any())
        <div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
            <p class="font-semibold">The Z-Reading was not saved.</p>
            <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    @if($gates !== [])
        <div class="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
            <p class="font-semibold">This Z-Reading can't be saved yet.</p>
            @foreach($gates as $gate)<p>{{ $gate }}</p>@endforeach
            <a href="{{ route('admin.petty-cash.index', ['branch_id' => $branch->id, 'movement_date' => $businessDate]) }}" class="mt-1 inline-block font-semibold underline">Open Shop Cash</a>
        </div>
    @endif

    @if($readOnly)
        <div class="rounded-md border border-border bg-smoke px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-950">
            Saved by {{ $reading->closer?->name ?? $reading->signature_name }} on {{ $reading->closed_at?->format('M d, Y h:i A') }}. Only an admin can change it.
        </div>
    @endif

    {{-- novalidate: a box in a closed step must not stop the save without a message; the server checks every field. --}}
    <form method="POST" action="{{ route('admin.z-readings.store') }}" novalidate @keydown.enter="nextField($event)">
        @csrf
        <input type="hidden" name="branch_id" value="{{ $branch->id }}">
        <input type="hidden" name="business_date" value="{{ $businessDate }}">

        <fieldset @disabled($readOnly) class="grid min-w-0 items-start gap-3 xl:grid-cols-2">
        {{-- Step 1 --}}
        <section id="step-1" class="{{ $card }} min-w-0 p-3 xl:col-span-2">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-sm font-semibold">Step 1 · Today's sales <span class="font-normal text-muted">(automatic)</span></h2>
                <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold" :class="tone(steps().sales.tone)" x-text="steps().sales.text"></span>
            </div>
            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:flex sm:flex-wrap sm:gap-x-6">
                @foreach(array_filter([
                    'Job orders' => number_format($sales['job_orders']),
                    'Total sales' => $peso($sales['total']),
                    'Paid in cash' => $peso($sales['cash']),
                    'Paid by GCash' => $peso($sales['gcash']),
                    'Paid by bank transfer' => $sales['bank'] > 0 ? $peso($sales['bank']) : null,
                    'Charged to account (PO / monthly)' => $sales['account'] > 0 ? $peso($sales['account']) : null,
                    'Still unpaid' => $peso($sales['unpaid']),
                    'Old orders paid today' => $peso($sales['old_orders_paid']),
                ]) as $label => $value)
                    <div><dt class="text-[11px] text-muted">{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
                @endforeach
            </dl>
            @unless($sales['matches'])
                <p class="mt-2 text-xs font-semibold text-red-700">Cash {{ $peso($sales['cash']) }} + GCash {{ $peso($sales['gcash']) }}{{ $sales['bank'] > 0 ? ' + Bank transfer '.$peso($sales['bank']) : '' }}{{ $sales['account'] > 0 ? ' + Account '.$peso($sales['account']) : '' }} + Unpaid {{ $peso($sales['unpaid']) }} = {{ $peso($sales['cash'] + $sales['gcash'] + $sales['bank'] + $sales['account'] + $sales['unpaid']) }}, but total sales is {{ $peso($sales['total']) }} — this does not add up. It is a POS problem, not your mistake; it has been reported.</p>
            @endunless
        </section>

        {{-- Step 2 --}}
        <section id="step-2" class="{{ $card }} min-w-0">
            <button type="button" @click="open[2] = ! open[2]" :aria-expanded="open[2]" class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left">
                <h2 class="text-sm font-semibold">Step 2 · Machine count</h2>
                <span class="flex items-center gap-2">
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold" :class="tone(steps().machines.tone)" x-text="steps().machines.text"></span>
                    <span data-lucide="chevron-down" class="h-4 w-4 text-muted transition-transform" :class="open[2] ? 'rotate-180' : ''"></span>
                </span>
            </button>
            <div x-show="open[2]" class="space-y-2 border-t border-border p-3 dark:border-gray-800">
                <p class="text-xs text-muted">Filled in from the job orders (the small number). Change a count only if the machine's own counter is different. Includes cycles after the last closing.</p>

                @if($machines === [])
                    <p class="text-sm text-muted">This branch has no machines.</p>
                @else
                    <table class="w-full text-left text-sm">
                        <thead class="text-[11px] uppercase text-muted">
                            <tr><th class="py-1 font-semibold">No.</th><th class="py-1 pl-8 font-semibold">Wash</th><th class="py-1 pl-8 font-semibold">Dry</th></tr>
                        </thead>
                        <tbody class="divide-y divide-border dark:divide-gray-800">
                            <template x-for="no in machineNumbers()" :key="no">
                                <tr>
                                    <td class="py-1 pr-2"><span class="font-semibold" x-text="'#' + no"></span> <span class="hidden text-[11px] text-muted sm:inline" x-text="machinePair(no)[0].model"></span></td>
                                    <template x-for="row in machinePair(no)" :key="row.label">
                                        <td class="py-1 pr-1">
                                            <span class="flex items-center gap-1.5">
                                                <span class="w-6 text-right text-xs text-muted" x-text="row.system" :title="row.system + ' from job orders'"></span>
                                                <input :name="field(row, 'count')" x-model.number="row.count" @input="row.auto = false" :placeholder="row.system" type="number" min="0" max="999999" step="1" inputmode="numeric" class="{{ $small }} w-16 text-right" :aria-label="'Count ' + row.label">
                                                <input type="hidden" :name="field(row, 'auto')" :value="row.auto ? 1 : 0">
                                                <span class="min-w-8 rounded-full border px-1.5 py-0.5 text-center text-[11px] font-semibold" :class="tone(machineState(row).tone)" :title="machineState(row).text" x-text="diff(row) === 0 ? '✓' : signed(diff(row))"></span>
                                            </span>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <template x-for="row in machines.filter(row => diff(row) !== 0)" :key="row.label">
                        <div class="rounded-md border border-border bg-smoke p-2 dark:border-gray-800 dark:bg-gray-950">
                            <p class="mb-1 text-xs font-semibold"><span x-text="row.label"></span>: <span class="font-normal" x-text="machineState(row).text"></span></p>
                            <div class="grid gap-1.5 sm:grid-cols-2">
                                <template x-if="diff(row) > 0">
                                        <select x-model="row.reason" class="{{ $small }} w-full" :aria-label="'Reason ' + row.label">
                                            <option value="">Pick a reason (optional)…</option>
                                            @foreach($nonJobCycleReasons as $reason => $reasonLabel)
                                                <option value="{{ $reason }}">{{ $reasonLabel }}</option>
                                            @endforeach
                                        </select>
                                </template>
                                <template x-if="diff(row) < 0">
                                        <select :name="field(row, 'fault')" x-model="row.reason" class="{{ $small }} w-full" :aria-label="'Reason ' + row.label">
                                            <option value="">Pick a reason (optional)…</option>
                                            @foreach($counterFaultReasons as $reason => $reasonLabel)
                                                <option value="{{ $reason }}">{{ $reasonLabel }}</option>
                                            @endforeach
                                        </select>
                                </template>
                                {{-- All extra cycles go under the one picked reason. --}}
                                <template x-if="diff(row) > 0 && rowReason(row)">
                                    <input type="hidden" :name="field(row, 'non_job_cycles') + '[' + rowReason(row) + ']'" :value="diff(row)">
                                </template>
                                <input :name="field(row, 'notes')" x-model="row.notes" maxlength="500" :placeholder="row.reason === 'other' ? 'Explain' : 'Notes (optional)'" :aria-label="'Notes ' + row.label" class="{{ $small }} w-full font-normal">
                                <input x-show="diff(row) > 0 && row.reason === 'not_recorded'" :name="field(row, 'jo_ref')" x-model="row.jo_ref" maxlength="50" placeholder="Job order # to add the cycle to" :aria-label="'Job order ' + row.label" class="{{ $small }} w-full font-normal sm:col-span-2">
                            </div>
                        </div>
                    </template>
                    <p class="text-xs text-muted" x-text="totalsLine()"></p>
                    <label class="flex items-center gap-2 text-sm font-semibold" title="If not ticked, it still saves and shows as not checked.">
                        <input type="hidden" name="machines_checked" value="0">
                        <input type="checkbox" name="machines_checked" value="1" x-model="machinesChecked" class="h-5 w-5 shrink-0 rounded border-border">
                        I looked at every machine and these counts match
                    </label>
                @endif
            </div>
        </section>

        {{-- Step 3 --}}
        <section id="step-3" class="{{ $card }} min-w-0">
            <button type="button" @click="open[3] = ! open[3]" :aria-expanded="open[3]" class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left">
                <h2 class="text-sm font-semibold">Step 3 · Cash drawer</h2>
                <span class="flex items-center gap-2">
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold" :class="tone(steps().cash.tone)" x-text="steps().cash.text"></span>
                    <span data-lucide="chevron-down" class="h-4 w-4 text-muted transition-transform" :class="open[3] ? 'rotate-180' : ''"></span>
                </span>
            </button>
            <div x-show="open[3]" class="space-y-2 border-t border-border p-3 dark:border-gray-800">
                <p class="text-xs text-muted">Count every bill and coin, including the float. Type how many pieces. Enter goes to the next box.</p>

                <div class="grid grid-cols-2 gap-x-4 gap-y-1.5">
                    @foreach($denominations as $value => $label)
                        <label class="grid grid-cols-[3.25rem_1fr] items-center gap-1.5 sm:grid-cols-[3.25rem_1fr_5rem]">
                            <span class="text-sm font-semibold">{{ $label }}</span>
                            <input name="cash_count[{{ $value }}]" x-model.number="counts['{{ $value }}']" type="number" min="0" step="1" inputmode="numeric" class="{{ $small }} w-full min-w-0 text-right" aria-label="{{ $label }} pieces">
                            <span class="hidden text-right text-xs text-muted sm:block" x-text="money(Number('{{ $value }}') * Number(counts['{{ $value }}'] || 0))"></span>
                        </label>
                    @endforeach
                </div>
                <div class="rounded-md border border-border py-1 text-xs dark:border-gray-800">
                    @foreach(array_filter([
                        ['Float at opening (from Shop Cash)', $shopCash['opening_float'], true],
                        ['+ Cash payments today', $shopCash['cash_payments'], true],
                        ['+ Owner added cash', $shopCash['owner_added'], $shopCash['owner_added'] > 0],
                        ['− Expenses paid from drawer', $shopCash['drawer_expenses'], $shopCash['drawer_expenses'] > 0],
                        ['− Deposited to bank during the day', $shopCash['extra_deposited'], $shopCash['extra_deposited'] > 0],
                        ['− Owner took cash', $shopCash['owner_took'], $shopCash['owner_took'] > 0],
                    ], fn ($line) => $line[2]) as [$label, $amount])
                        <div class="{{ $line }}"><span class="text-muted">{{ $label }}</span><span>{{ $peso($amount) }}</span></div>
                    @endforeach
                    <div class="{{ $line }} font-semibold"><span>= Should be in drawer</span><span>{{ $peso($closing['should_be']) }}</span></div>
                    <div class="{{ $line }} font-semibold"><span>You counted</span><span x-text="money(actualCash())"></span></div>
                </div>
            </div>
        </section>

        {{-- Step 4 --}}
        <section id="step-4" class="{{ $card }} min-w-0">
            <button type="button" @click="open[4] = ! open[4]" :aria-expanded="open[4]" class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left">
                <h2 class="text-sm font-semibold">Step 4 · GCash wallet</h2>
                <span class="flex items-center gap-2">
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold" :class="tone(steps().gcash.tone)" x-text="steps().gcash.text"></span>
                    <span data-lucide="chevron-down" class="h-4 w-4 text-muted transition-transform" :class="open[4] ? 'rotate-180' : ''"></span>
                </span>
            </button>
            <div x-show="open[4]" class="space-y-2 border-t border-border p-3 dark:border-gray-800">
                <p class="text-xs text-muted">Type the balance in the GCash app. Record GCash expenses first.</p>

                <div class="rounded-md border border-border py-1 text-xs dark:border-gray-800">
                    <div class="{{ $line }}"><span class="text-muted">Balance at last Z-Reading</span>@if($closing['first'])<span x-text="money(gcashOpening)"></span>@else<span>{{ $peso($closing['gcash_opening']) }}</span>@endif</div>
                    <div class="{{ $line }}"><span class="text-muted">+ GCash payments today</span><span>{{ $peso($closing['gcash_payments']) }}</span></div>
                    @if($closing['gcash_funding'] > 0)<div class="{{ $line }}"><span class="text-muted">+ Owner added to GCash</span><span>{{ $peso($closing['gcash_funding']) }}</span></div>@endif
                    @if($closing['gcash_expenses'] > 0)<div class="{{ $line }}"><span class="text-muted">− Paid with GCash (expenses)</span><span>{{ $peso($closing['gcash_expenses']) }}</span></div>@endif
                    @if($closing['gcash_repayments'] > 0)<div class="{{ $line }}"><span class="text-muted">− Payables paid with GCash</span><span>{{ $peso($closing['gcash_repayments']) }}</span></div>@endif
                    <div x-show="transfer" x-cloak class="{{ $line }}"><span class="text-muted">− Sent to bank + fee</span><span x-text="money(Number(transferAmount || 0) + Number(transferFee || 0))"></span></div>
                    <div class="{{ $line }} font-semibold"><span>= Should be in GCash</span><span x-text="money(expectedGcash())"></span></div>
                </div>
                <div class="grid items-end gap-2 sm:grid-cols-2">
                    @if($closing['first'])
                        <label class="block text-xs font-medium">GCash balance at the start (first Z, admin only)
                            <input name="gcash_opening" x-model="gcashOpening" type="number" min="0" step="0.01" inputmode="decimal" class="mt-1 {{ $input }}">
                        </label>
                    @endif
                    <label class="block text-xs font-medium">Balance shown in the GCash app now
                        <input name="actual_gcash_amount" x-model="actualGcash" type="number" min="0" step="0.01" inputmode="decimal" class="mt-1 {{ $input }}">
                    </label>
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="gcash_transfer" value="0">
                    <input type="checkbox" name="gcash_transfer" value="1" x-model="transfer" class="h-5 w-5 shrink-0 rounded border-border">
                    GCash was sent to the bank today (owner)
                </label>
                <div x-show="transfer" x-cloak class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <label class="text-xs text-muted">Amount sent
                        <input name="gcash_transfer_amount" x-model="transferAmount" type="number" min="0" step="0.01" inputmode="decimal" class="mt-1 {{ $input }}">
                    </label>
                    <label class="text-xs text-muted">GCash fee
                        <input name="gcash_transfer_fee" x-model="transferFee" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0" class="mt-1 {{ $input }}">
                    </label>
                    <label class="col-span-2 text-xs text-muted sm:col-span-1">Reference #
                        <input name="gcash_transfer_ref" x-model="transferRef" maxlength="50" class="mt-1 {{ $input }}">
                    </label>
                </div>
            </div>
        </section>

        {{-- Step 5 --}}
        <section id="step-5" class="{{ $card }} min-w-0">
            <button type="button" @click="open[5] = ! open[5]" :aria-expanded="open[5]" class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left">
                <h2 class="text-sm font-semibold">Step 5 · Bank deposit</h2>
                <span class="flex items-center gap-2">
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold" :class="tone(steps().deposit.tone)" x-text="steps().deposit.text"></span>
                    <span data-lucide="chevron-down" class="h-4 w-4 text-muted transition-transform" :class="open[5] ? 'rotate-180' : ''"></span>
                </span>
            </button>
            <div x-show="open[5]" class="space-y-2 border-t border-border p-3 dark:border-gray-800">
                <p class="text-xs text-muted">{{ $closing['bag_due'] > 0 ? "Type the amount and number on the deposit slip, and keep the slip." : "There is no deposit bag from the last closing. Nothing to deposit today." }}</p>

                @if($closing['bag_due'] > 0)
                    <div class="rounded-md border border-border py-1 text-xs dark:border-gray-800">
                        <div class="{{ $line }} font-semibold"><span>Bag from {{ $closing['previous']?->business_date?->format('M d') ?? 'last' }} closing (sealed amount)</span><span>{{ $peso($closing['bag_due']) }}</span></div>
                    </div>
                    <div x-show="! carried" class="grid grid-cols-2 gap-2">
                        <label class="block text-xs font-medium">Amount on deposit slip
                            <input name="deposit_slip_amount" x-model="slipAmount" type="number" min="0" step="0.01" inputmode="decimal" class="mt-1 {{ $input }}">
                        </label>
                        <label class="block text-xs font-medium">Slip / reference #
                            <input name="deposit_slip_ref" x-model="slipRef" maxlength="50" class="mt-1 {{ $input }}">
                        </label>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="deposit_carried_over" value="0">
                        <input type="checkbox" name="deposit_carried_over" value="1" x-model="carried" class="h-5 w-5 shrink-0 rounded border-border">
                        Not deposited today — bag stays in the safe
                    </label>
                @endif
            </div>
        </section>

        {{-- Close the day --}}
        <section id="close" class="min-w-0 rounded-lg border-2 border-primary/60 bg-white p-3 shadow-sm xl:col-span-2 dark:bg-gray-900">
            <h2 class="text-sm font-semibold">Close the day</h2>
            <div class="mt-2 grid gap-3 md:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium">Float left in drawer for tomorrow
                        <input name="float_for_tomorrow" x-model="floatForTomorrow" type="number" min="0" step="1" inputmode="numeric" class="mt-1 {{ $input }}">
                    </label>
                    <p x-show="floatError()" x-cloak class="mt-1 text-xs font-medium text-red-700" x-text="floatError()"></p>
                </div>
                <div class="rounded-md bg-amber-50 px-3 py-2 text-sm dark:bg-amber-950/30">
                    <p class="flex justify-between gap-2 font-semibold"><span>Put in the deposit bag</span><span x-text="money(depositBag())"></span></p>
                    <p class="text-xs text-muted" x-text="carried && bagDue > 0 ? 'Cash above the float, plus the bag not deposited today (' + money(bagDue) + '). Seal it and lock it in the safe.' : 'Cash above the float. Write the amount and date, seal it and lock it in the safe.'"></p>
                </div>
                <label class="block text-xs font-medium"><span x-text="missed ? 'Explain the missed day (required)' : off() ? 'Explain the over/short (optional)' : 'Remarks (optional)'"></span>
                    <textarea name="remarks" x-model="remarks" rows="2" maxlength="1000" class="mt-1 w-full rounded-md border border-border bg-white px-2.5 py-1.5 text-sm dark:border-gray-800 dark:bg-gray-950"></textarea>
                </label>
                @if($editing)
                    <label class="block text-xs font-medium md:col-span-3">Reason for changing this saved Z-Reading (required)
                        <textarea name="edit_reason" x-model="editReason" rows="1" maxlength="500" class="mt-1 w-full rounded-md border border-border bg-white px-2.5 py-1.5 text-sm dark:border-gray-800 dark:bg-gray-950"></textarea>
                    </label>
                @endif
            </div>
        </section>
        </fieldset>

        @unless($readOnly)
            {{-- Always in view: what is missing, and Save. Room on the right is for the assistant button. --}}
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-border bg-white/95 py-2 pl-4 pr-24 backdrop-blur dark:border-gray-800 dark:bg-gray-950/95 xl:left-64" :class="desktopSidebarOpen ? '' : 'xl:!left-0'">
                <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                    <p class="text-xs text-muted sm:text-sm" x-text="stillNeeded().length ? 'Still needed: ' + stillNeeded().join(', ') + '.' : (off() ? 'Saving with an over/short. The owner will be notified.' : machinesOff() ? 'Ready to close. ' + machinesOff() + ' machine(s) do not match the job orders.' : 'Everything matches. Ready to close.')"></p>
                    <button type="submit" :disabled="blocked || stillNeeded().length > 0" class="inline-flex h-10 shrink-0 items-center justify-center rounded-md px-5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50" :class="off() ? 'bg-red-700' : 'bg-primary'">
                        <span x-text="off() ? 'Save with over/short' : 'Save Z-Reading'"></span>
                    </button>
                </div>
            </div>
        @endunless
    </form>
</div>

@endsection
