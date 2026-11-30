<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $documentNumber ?? $reading->reading_number }}</title>
    <style>
        @page { margin: 10px; }
        body { color:#000; font-family:DejaVu Sans,sans-serif; font-size:6px; line-height:1.15; }
        table { border-collapse:collapse; width:100%; }
        th, td { border:1px solid #111; padding:1.5px 2px; vertical-align:middle; }
        th { background:#f2f2f2; font-size:5.5px; text-align:center; text-transform:uppercase; }
        .title { font-size:10px; font-weight:bold; text-align:center; }
        .meta td { padding:1px 3px; }
        .meta td:first-child { background:#f2f2f2; font-weight:bold; text-align:right; width:42%; }
        .right { text-align:right; }
        .center { text-align:center; }
        .blue { background:#d9e5f6; font-weight:bold; }
        .yellow { background:#fff563; font-weight:bold; }
        .total { background:#f2f2f2; font-weight:bold; }
        .section-title { background:#dcdcdc; font-size:6px; }
        .no-border { border:0; padding:0; vertical-align:top; }
        .gap { margin-top:4px; }
        .stack { margin-top:3px; }
        .block { page-break-inside:avoid; }
        .signature { border-top:1px solid #111; margin-top:16px; padding-top:2px; text-align:center; }
        .muted { color:#555; }
    </style>
</head>
<body>
@php
    $currency = $settings->currency ?? 'PHP';
    $orders = collect($details['job_order_items'] ?? []);
    $expenseItems = collect(data_get($details, 'expense_breakdown.items', []));
    $previousPayments = collect(data_get($details, 'payment_breakdown.previous_payment_items', []));
    $inventoryUsage = collect($details['inventory_usage'] ?? []);
    $serviceTotals = collect($details['service_totals'] ?? [])->values();
    $machineCycles = collect($details['machine_cycles'] ?? []);
    $machineCounters = collect($reading->machine_counters ?? []);
    $machineCount = max(1, (int) $reading->branch?->machine_count, (int) $machineCounters->keys()->max(), (int) $machineCycles->max('machine_number'));
    // Space saver: no empty filler rows, just the day's orders (or one "none" row).
    $money = fn ($value) => number_format((float) $value, 2);
    $columns = collect($details['sales_columns'] ?? [])
        ->filter()
        ->values();
    if ($columns->isEmpty()) {
        $columns = collect(['Full Service', 'Extra Services', 'Add-ons']);
    }
    $salesColspan = 11 + $columns->count();
    $cashOnHand = (float) $reading->expected_cash_amount
        + (float) data_get($details, 'expense_breakdown.money_movements.cash_in', 0);
    $totalExpenses = (float) $expenseItems->sum('amount');
    $storeCashExpenses = (float) data_get($details, 'expense_breakdown.store_cash', 0);
    $storeGcashExpenses = (float) data_get($details, 'expense_breakdown.store_gcash', 0);
    $storeBankExpenses = (float) data_get($details, 'expense_breakdown.store_bank', 0);

    // Cash count in two side-by-side halves instead of one tall column.
    $denominationRows = collect($denominations)->map(fn ($label, $value) => [
        'label' => $label,
        'quantity' => $quantity = (int) data_get($reading->cash_count, $value, 0),
        'amount' => (float) $value * $quantity,
    ])->values();
    $denominationHalves = $denominationRows->chunk((int) ceil(max(1, $denominationRows->count()) / 2))->map->values()->values();
    $denominationLeft = $denominationHalves->get(0, collect());
    $denominationRight = $denominationHalves->get(1, collect());

    // The consolidated report shares this view and adds up days, so it has no reasons.
    $nonJobCycleReasons ??= [];
    $counterFaultReasons ??= [];
    $machineRows = collect(range(1, $machineCount))->map(function ($machine) use ($reading, $machineCycles, $nonJobCycleReasons, $counterFaultReasons) {
        $cells = [];
        $notes = [];
        foreach (['wash', 'dry'] as $type) {
            $counter = (array) data_get($reading->machine_counters, $machine.'.'.$type, []);
            $system = (int) ($counter['system_cycles'] ?? $machineCycles->where('machine_number', $machine)->where('cycle_type', $type)->sum('cycle_count'));
            $count = (int) ($counter['total'] ?? $system);
            $nonJob = (int) ($counter['non_job_total'] ?? 0);
            $cells[$type] = ['count' => $count, 'system' => $system, 'non_job' => $nonJob, 'unexplained' => (int) ($counter['unexplained_cycles'] ?? ($count - $system - $nonJob))];
            $reason = collect($counter['non_job_cycles'] ?? [])->filter(fn ($times) => (int) $times > 0)->map(fn ($times, $key) => ($nonJobCycleReasons[$key] ?? str($key)->replace('_', ' ')->title()).': '.$times)->implode(', ')
                ?: ($counterFaultReasons[$counter['fault'] ?? ''] ?? '');
            $parts = array_filter([
                // Readings saved before counts replaced the machine's own Start and End.
                isset($counter['beginning'], $counter['ending']) ? $counter['beginning'].' to '.$counter['ending'] : null,
                $reason.(filled($counter['jo_ref'] ?? null) ? ' (JO '.$counter['jo_ref'].')' : ''),
                $counter['notes'] ?? null,
            ], 'filled');
            if ($parts) {
                $notes[] = ucfirst($type).' — '.implode('; ', $parts);
            }
        }

        return ['machine' => $machine, 'cells' => $cells, 'notes' => implode(' · ', $notes)];
    });
@endphp

{{-- ─── Header ─── --}}
<table style="margin-bottom:3px;">
    <tr>
        <td class="no-border" style="width:24%;">
            <table class="meta">
                <tr><td>{{ isset($dateRangeLabel) ? 'Date Range' : 'Date' }}</td><td>{{ $dateRangeLabel ?? $reading->business_date?->format('M d, Y') }}</td></tr>
                <tr><td>{{ $attendantLabel ?? 'Laundry Attendant' }}</td><td>{{ $reading->preparer?->name ?? $reading->signature_name }}</td></tr>
            </table>
        </td>
        <td class="no-border title">
            {{ strtoupper($settings->business_name ?? 'Laundry System') }}<br>
            {{ strtoupper($documentTitle ?? 'DAILY Z READING') }} - {{ strtoupper($reading->branch?->name) }}
        </td>
        <td class="no-border right" style="width:24%;">
            <strong>{{ $documentNumber ?? $reading->reading_number }}</strong><br>
            <span class="muted">{{ ($generatedAt ?? $reading->closed_at)?->format('M d, Y h:i A') }}</span>
        </td>
    </tr>
</table>

{{-- ─── 1. Sales: one row per job order ─── --}}
<table>
    <thead>
        <tr>
            <th style="width:2%;">#</th>
            <th style="width:9%;">Name</th>
            <th style="width:9%;">Address</th>
            <th style="width:4%;">Time</th>
            @foreach($columns as $label)<th>{{ $label }}</th>@endforeach
            <th>Amount</th><th>Cash</th><th>GCash</th><th>Bank</th><th>Reference #</th><th>Unpaid</th><th style="width:8%;">Remarks</th>
        </tr>
    </thead>
    <tbody>
        @forelse($orders as $index => $order)
            @php
                $payments = collect($order['payments'] ?? []);
                $references = $payments->pluck('reference_no')->filter()->implode(', ');
            @endphp
            <tr>
                <td class="center">{{ $loop->iteration }}</td>
                <td>{{ $order['customer_name'] ?? '' }}</td>
                <td>{{ $order['address'] ?? '' }}</td>
                <td class="center">{{ \Illuminate\Support\Carbon::parse($order['created_at'])->format('h:i A') }}</td>
                @foreach($columns as $key)
                    <td class="right">{{ ($amount = (float) data_get($order, "service_amounts.{$key}", 0)) > 0 ? $money($amount) : '' }}</td>
                @endforeach
                <td class="right">{{ $money($order['total']) }}</td>
                <td class="right">{{ ($amount = (float) $payments->where('type', 'cash')->sum('amount')) > 0 ? $money($amount) : '' }}</td>
                <td class="right">{{ ($amount = (float) $payments->where('type', 'gcash')->sum('amount')) > 0 ? $money($amount) : '' }}</td>
                <td class="right">{{ ($amount = (float) $payments->where('type', 'bank')->sum('amount')) > 0 ? $money($amount) : '' }}</td>
                <td>{{ $references }}</td>
                <td class="right">{{ (float) ($order['balance'] ?? 0) > 0 ? $money($order['balance']) : '' }}</td>
                <td>{{ $order['notes'] ?? '' }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $salesColspan }}" class="center muted">No job orders</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="4" class="right">TOTAL ({{ $orders->count() }})</td>
            @foreach($columns as $key)
                <td class="right">{{ $money($orders->sum(fn ($order) => data_get($order, "service_amounts.{$key}", 0))) }}</td>
            @endforeach
            <td class="right">{{ $money($details['daily_total_sales']) }}</td>
            <td class="right">{{ $money(data_get($details, 'payment_breakdown.current_sales.cash', 0)) }}</td>
            <td class="right">{{ $money(data_get($details, 'payment_breakdown.current_sales.gcash', 0)) }}</td>
            <td class="right">{{ $money(data_get($details, 'payment_breakdown.current_sales.bank', 0)) }}</td>
            <td></td>
            <td class="right">{{ $money($details['daily_unpaid_amount']) }}</td>
            <td></td>
        </tr>
    </tbody>
</table>

{{-- ─── 2. Services · Machines · Inventory & previous payments ─── --}}
<table class="gap block">
    <tr>
        <td class="no-border" style="width:31%; padding-right:4px;">
            <table>
                <tr><th colspan="4" class="section-title">Service Totals</th></tr>
                <tr><th>Category</th><th>Service</th><th>Qty</th><th>Amount</th></tr>
                @forelse($serviceTotals as $service)
                    <tr>
                        <td>{{ $service['category_name'] ?? '' }}</td>
                        <td>{{ $service['service_name'] ?? '' }}</td>
                        <td class="right">{{ number_format((float) ($service['quantity'] ?? 0), 2) }}</td>
                        <td class="right">{{ $money($service['total_amount'] ?? 0) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="center muted">No service entries</td></tr>
                @endforelse
                <tr class="total"><td colspan="3">Total</td><td class="right">{{ $money($serviceTotals->sum('total_amount')) }}</td></tr>
            </table>
        </td>
        <td class="no-border" style="width:38%; padding-right:4px;">
            <table>
                <tr><th colspan="10" class="section-title">Machine Counters</th></tr>
                <tr><th rowspan="2">#</th><th colspan="4">Wash</th><th colspan="4">Dry</th><th rowspan="2" style="width:30%;">Reason / Notes</th></tr>
                <tr>@foreach(['wash', 'dry'] as $type)<th>Count</th><th>JO</th><th>Non-job</th><th>Unexpl.</th>@endforeach</tr>
                @foreach($machineRows as $row)
                    <tr>
                        <td class="center">{{ $row['machine'] }}</td>
                        @foreach($row['cells'] as $cell)
                            <td class="right blue">{{ $cell['count'] }}</td><td class="right">{{ $cell['system'] }}</td><td class="right">{{ $cell['non_job'] }}</td><td class="right {{ $cell['unexplained'] === 0 ? '' : 'yellow' }}">{{ $cell['unexplained'] }}</td>
                        @endforeach
                        <td>{{ $row['notes'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td class="center">Total</td>
                    @foreach(['wash', 'dry'] as $type)
                        @foreach(['count', 'system', 'non_job', 'unexplained'] as $key)<td class="right">{{ number_format($machineRows->sum('cells.'.$type.'.'.$key)) }}</td>@endforeach
                    @endforeach
                    <td></td>
                </tr>
            </table>
        </td>
        <td class="no-border" style="width:31%;">
            <table>
                <tr><th colspan="3" class="section-title">Inventory Used</th></tr>
                <tr><th>Item</th><th>Qty</th><th>Unit</th></tr>
                @forelse($inventoryUsage as $usage)
                    <tr><td>{{ $usage['item_name'] }}</td><td class="right">{{ number_format((float) $usage['quantity'], 2) }}</td><td>{{ $usage['unit'] }}</td></tr>
                @empty
                    <tr><td colspan="3" class="center muted">No inventory usage</td></tr>
                @endforelse
            </table>
            <table class="stack">
                <tr><th colspan="6" class="section-title">Previous Payments</th></tr>
                <tr><th>Date</th><th>Name</th><th>JO #</th><th>Ref #</th><th>Type</th><th>Amount</th></tr>
                @forelse($previousPayments as $payment)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($payment['paid_at'])->format('M d') }}</td>
                        <td>{{ $payment['customer_name'] }}</td>
                        <td>{{ $payment['job_order_number'] }}</td>
                        <td>{{ $payment['reference_no'] }}</td>
                        <td class="center">{{ strtoupper($payment['type']) }}</td>
                        <td class="right">{{ $money($payment['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="center muted">No previous payments</td></tr>
                @endforelse
                <tr class="total">
                    <td colspan="5">Cash {{ $money($previousPayments->where('type', 'cash')->sum('amount')) }} · GCash {{ $money($previousPayments->where('type', 'gcash')->sum('amount')) }} · Bank {{ $money($previousPayments->where('type', 'bank')->sum('amount')) }}</td>
                    <td class="right">{{ $money($previousPayments->sum('amount')) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- ─── 3. Cash drawer & count · Closing steps · Expenses ─── --}}
<table class="gap block">
    <tr>
        <td class="no-border" style="width:31%; padding-right:4px;">
            <table>
                <tr><th colspan="2" class="section-title">Cash Drawer</th></tr>
                <tr><td>Cash Collections + Cash In</td><td class="right">{{ $money($cashOnHand) }}</td></tr>
                <tr><td>Store Cash Expenses</td><td class="right">{{ $money($storeCashExpenses) }}</td></tr>
                <tr><td>Cash Out (incl. bank deposits)</td><td class="right">{{ $money(data_get($details, 'expense_breakdown.money_movements.cash_out', 0)) }}</td></tr>
                <tr><td>Bank Deposits (bag + extra)</td><td class="right">{{ $money(data_get($details, 'expense_breakdown.money_movements.bank_deposits', 0)) }}</td></tr>
                <tr class="yellow"><td>Expected Cash Drawer</td><td class="right">{{ $money($reading->expected_cash_drawer_amount) }}</td></tr>
            </table>
            <table class="stack">
                <tr><th colspan="6" class="section-title">Cash Count</th></tr>
                <tr><th>Bill</th><th>Qty</th><th>Amount</th><th>Bill</th><th>Qty</th><th>Amount</th></tr>
                @foreach($denominationLeft as $i => $left)
                    @php $right = $denominationRight->get($i); @endphp
                    <tr>
                        <td>{{ $left['label'] }}</td><td class="right">{{ $left['quantity'] }}</td><td class="right">{{ $money($left['amount']) }}</td>
                        <td>{{ $right['label'] ?? '' }}</td><td class="right">{{ $right ? $right['quantity'] : '' }}</td><td class="right">{{ $right ? $money($right['amount']) : '' }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="5">You counted</td><td class="right">{{ $money($reading->actual_cash_amount) }}</td></tr>
            </table>
        </td>
        <td class="no-border" style="width:38%; padding-right:4px;">
            @if($reading->status)
                @php
                    $diffText = fn ($diff) => abs((float) $diff) < 0.005 ? 'Balanced' : (((float) $diff > 0 ? 'Over ' : 'Short ').$money(abs((float) $diff)));
                    $machineOff = collect($reading->machine_counters ?? [])->flatMap(fn ($types) => array_values($types))->whereNotIn('reconciliation_status', ['matched', 'explained'])->count();
                @endphp
                <table>
                    <tr><th colspan="3" class="section-title">Closing steps — {{ $reading->status === 'balanced' ? 'BALANCED' : 'WITH OVER/SHORT' }}</th></tr>
                    <tr><td style="width:18%;">1 Sales</td><td colspan="2" class="right">{{ $money($details['daily_total_sales']) }}</td></tr>
                    <tr><td>2 Machines</td><td colspan="2" class="right">{{ $machineOff ? $machineOff.' machine(s) off' : 'All machines OK' }}{{ $reading->machines_checked === null ? '' : ($reading->machines_checked ? ' · Checked on machines' : ' · Not checked on machines') }}</td></tr>
                    <tr><td>3 Cash drawer</td><td>Opening {{ $money($reading->opening_float) }} · Should be {{ $money($reading->expected_cash_drawer_amount) }} · Counted {{ $money($reading->actual_cash_amount) }}</td><td class="right" style="width:14%;">{{ $diffText($reading->cash_diff) }}</td></tr>
                    <tr><td>4 GCash</td><td>Last Z {{ $money($reading->gcash_opening) }} · Should be {{ $money($reading->expected_gcash_amount) }} · App {{ $money($reading->actual_gcash_amount) }}@if($reading->gcash_transfer_amount) · Sent to bank {{ $money($reading->gcash_transfer_amount) }} (fee {{ $money($reading->gcash_transfer_fee) }}, ref {{ $reading->gcash_transfer_ref }})@endif</td><td class="right">{{ $diffText($reading->gcash_diff) }}</td></tr>
                    <tr><td>5 Bank deposit</td><td>Bag {{ $money($reading->bag_due) }}@if($reading->deposit_carried_over) · Not deposited, carried to tonight's bag @elseif((float) $reading->bag_due > 0) · Slip {{ $money($reading->deposit_slip_amount) }} #{{ $reading->deposit_slip_ref }}@endif</td><td class="right">{{ (float) $reading->bag_due <= 0 ? 'No bag' : ($reading->deposit_carried_over ? 'Carried' : $diffText($reading->deposit_diff)) }}</td></tr>
                    <tr class="yellow"><td>Float for tomorrow</td><td colspan="2" class="right">{{ $money($reading->float_for_tomorrow) }}</td></tr>
                    <tr class="yellow"><td>Deposit bag sealed</td><td colspan="2" class="right">{{ $money($reading->deposit_bag_amount) }}</td></tr>
                    <tr><td>Closed by</td><td colspan="2" class="right">{{ $reading->closer?->name ?? $reading->signature_name }} · {{ $reading->closed_at?->format('M d, Y h:i A') }}</td></tr>
                </table>
            @else
                <table>
                    <tr><th colspan="2" class="section-title">Summary</th></tr>
                    <tr><td>Expected Cash Drawer</td><td class="right">{{ $money($reading->expected_cash_drawer_amount) }}</td></tr>
                    <tr><td>Expected GCash</td><td class="right">{{ $money($reading->expected_gcash_amount) }}</td></tr>
                    <tr><td>Actual GCash</td><td class="right">{{ $money($reading->actual_gcash_amount) }}</td></tr>
                    @if($showBank ?? false)
                        <tr><td>Expected Bank</td><td class="right">{{ $money($reading->expected_bank_amount) }}</td></tr>
                        <tr><td>Actual Bank</td><td class="right">{{ $money($reading->actual_bank_amount) }}</td></tr>
                    @endif
                    <tr class="yellow"><td>Over / Short</td><td class="right">{{ $money($reading->over_short_amount) }}</td></tr>
                </table>
            @endif
            @if(filled($reading->remarks))
                <table class="stack">
                    <tr><td><strong>Remarks:</strong> {{ $reading->remarks }}</td></tr>
                </table>
            @endif
        </td>
        <td class="no-border" style="width:31%;">
            <table>
                <tr><th colspan="4" class="section-title">Expenses</th></tr>
                <tr><th>Expense</th><th>Paid via</th><th>Ref / Remarks</th><th>Amount</th></tr>
                @forelse($expenseItems as $expense)
                    <tr>
                        <td>{{ $expense['title'] }}<br><span class="muted">{{ $expense['category'] }}</span></td>
                        <td>{{ strtoupper($expense['payment_method'] ?: 'cash') }} · {{ $expense['paid_from'] === 'owner' ? 'Owner (reimb.)' : 'Store' }}</td>
                        <td>{{ $expense['reference_no'] ?: $expense['remarks'] }}</td>
                        <td class="right">{{ $money($expense['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="center muted">No expenses</td></tr>
                @endforelse
                <tr><td colspan="3">Store Cash</td><td class="right">{{ $money($storeCashExpenses) }}</td></tr>
                <tr><td colspan="3">Store GCash</td><td class="right">{{ $money($storeGcashExpenses) }}</td></tr>
                @if($showBank ?? false)<tr><td colspan="3">Store Bank</td><td class="right">{{ $money($storeBankExpenses) }}</td></tr>@endif
                <tr><td colspan="3">Owner-Paid (not counted)</td><td class="right">{{ $money(data_get($details, 'expense_breakdown.owner', 0)) }}</td></tr>
                <tr class="total"><td colspan="3">All Recorded Expenses</td><td class="right">{{ $money($totalExpenses) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- ─── Signatures ─── --}}
<table class="block" style="margin-top:4px;">
    <tr>
        <td class="no-border" style="width:33%; padding:0 18px;"><div class="signature">{{ $reading->signature_name }}<br><span class="muted">Prepared by</span></div></td>
        <td class="no-border" style="width:33%; padding:0 18px;"><div class="signature">{{ collect($signatories['branch_manager'] ?? [])->first() }}<br><span class="muted">Checked by</span></div></td>
        <td class="no-border" style="width:33%; padding:0 18px;"><div class="signature">&nbsp;<br><span class="muted">Approved by</span></div></td>
    </tr>
</table>
</body>
</html>
