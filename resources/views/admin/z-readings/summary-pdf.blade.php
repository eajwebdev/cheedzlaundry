<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $reading->reading_number }} Summary</title>
    <style>
        @page { margin: 22px 28px 30px; }
        body { color:#1a1a1a; font-family:DejaVu Sans,sans-serif; font-size:7.5px; line-height:1.2; }
        table { border-collapse:collapse; width:100%; }
        .grid th, .grid td { border:1px solid #c9ced6; padding:2px 5px; vertical-align:middle; }
        .grid th { background:#eef2f7; color:#33415c; font-size:7px; letter-spacing:.3px; text-align:left; text-transform:uppercase; }
        .grid th.right { text-align:right; }
        .section { background:#1f3a5f !important; color:#fff !important; font-size:7.5px !important; letter-spacing:.6px; }
        .right { text-align:right; }
        .center { text-align:center; }
        .muted { color:#6b7280; }
        .small { font-size:6.8px; }
        .strong { font-weight:bold; }
        .sub td { background:#f7f9fb; font-weight:bold; }
        .grand td { background:#e3ebf5; font-weight:bold; }
        .over { color:#0f7a3d; font-weight:bold; }
        .short { color:#b42318; font-weight:bold; }
        .col { vertical-align:top; padding:0; border:0; }
        .gap { margin-top:7px; }
        .block { page-break-inside:avoid; }
        .head td { border:0; padding:0; vertical-align:top; }
        .biz { font-size:14px; font-weight:bold; color:#1f3a5f; }
        .doc-title { font-size:12px; font-weight:bold; letter-spacing:.8px; color:#1f3a5f; }
        .rule { border-bottom:2px solid #1f3a5f; margin:7px 0 8px; }
        .meta td { border:1px solid #c9ced6; padding:3px 6px; }
        .meta .label { background:#eef2f7; color:#33415c; font-size:6.8px; text-transform:uppercase; width:12%; }
        .banner { padding:6px 8px; font-size:9px; font-weight:bold; border:1px solid; }
        .banner.ok { background:#ecfdf3; border-color:#a6e3bd; color:#0f7a3d; }
        .banner.bad { background:#fef3f2; border-color:#f4b7b1; color:#b42318; }
        .banner.na { background:#f7f9fb; border-color:#c9ced6; color:#33415c; }
        .signature { border-top:1px solid #1a1a1a; margin-top:24px; padding-top:3px; text-align:center; }
        .footer { position:fixed; bottom:-22px; left:0; right:0; font-size:6.5px; color:#6b7280; }
    </style>
</head>
<body>
@php
    $money = fn ($value) => number_format((float) $value, 2);
    // Over is positive, short is negative; shown in parentheses like an accounting report.
    $diff = function ($value) use ($money) {
        $value = round((float) $value, 2);
        if (abs($value) < 0.005) {
            return '<span class="muted">0.00</span>';
        }

        return $value > 0
            ? '<span class="over">'.$money($value).' over</span>'
            : '<span class="short">('.$money(abs($value)).') short</span>';
    };

    $orders = collect($details['job_order_items'] ?? []);
    $expenses = collect(data_get($details, 'expense_breakdown.items', []));
    $movements = collect(data_get($details, 'expense_breakdown.money_movements.items', []))->reject(fn ($item) => $item['voided'] ?? false)->values();
    $oldPayments = collect(data_get($details, 'payment_breakdown.previous_payment_items', []));
    $categories = collect($details['service_totals'] ?? [])
        ->groupBy('category_name')
        ->map(fn ($rows, $name) => ['name' => $name, 'quantity' => $rows->sum('quantity'), 'amount' => $rows->sum('total_amount')])
        ->values();

    $sales = $closing['sales'];
    $today = (array) data_get($details, 'payment_breakdown.current_sales', []);
    $old = (array) data_get($details, 'payment_breakdown.previous_payments', []);
    $showBankColumn = $showBank || (float) ($today['bank'] ?? 0) > 0 || (float) ($old['bank'] ?? 0) > 0;

    // Cash drawer flow, using the same formula as the closing step.
    $cashCollections = (float) data_get($details, 'payment_breakdown.amounts.cash', 0);
    $cashIn = (float) data_get($details, 'expense_breakdown.money_movements.cash_in', 0);
    $cashOut = (float) data_get($details, 'expense_breakdown.money_movements.cash_out', 0);
    $storeCash = (float) data_get($details, 'expense_breakdown.store_cash', 0);
    $drawerNow = round((float) $reading->opening_float + $cashCollections + $cashIn - $storeCash - $cashOut, 2);
    $drawerChanged = $reading->status && abs($drawerNow - (float) $reading->expected_cash_drawer_amount) >= 0.005;

    // GCash wallet flow.
    $gcashCollections = (float) data_get($details, 'payment_breakdown.amounts.gcash', 0);
    $gcashFunding = (float) data_get($details, 'expense_breakdown.accounts_payable.gcash_funding', 0);
    $gcashRepayments = (float) data_get($details, 'expense_breakdown.accounts_payable.gcash_repayments', 0);
    $gcashExpenses = (float) data_get($details, 'expense_breakdown.store_gcash', 0);
    $gcashNow = round((float) $reading->gcash_opening + $gcashCollections + $gcashFunding - $gcashExpenses - $gcashRepayments - (float) $reading->gcash_transfer_amount - (float) $reading->gcash_transfer_fee, 2);
    $gcashChanged = $reading->status && abs($gcashNow - (float) $reading->expected_gcash_amount) >= 0.005;

    $bagDue = (float) $reading->bag_due;
    $depositChecked = $reading->status && $bagDue > 0 && ! $reading->deposit_carried_over;
    $netDiff = (float) $reading->cash_diff + (float) $reading->gcash_diff + ($depositChecked ? (float) $reading->deposit_diff : 0);

    $offParts = collect([
        'Cash' => (float) $reading->cash_diff,
        'GCash' => (float) $reading->gcash_diff,
        'Deposit slip' => $depositChecked ? (float) $reading->deposit_diff : 0,
    ])->reject(fn ($value) => abs($value) < 0.005)
        ->map(fn ($value, $label) => $label.' '.($value > 0 ? 'over ' : 'short ').$money(abs($value)));
@endphp

<div class="footer">
    {{ $settings->business_name ?? config('app.name') }} · {{ $reading->reading_number }} · Z-Reading Summary · Printed {{ $generatedAt->format('M d, Y h:i A') }}
</div>

{{-- Header --}}
<table class="head">
    <tr>
        <td style="width:60%;">
            <div class="biz">{{ $settings->business_name ?? config('app.name') }}</div>
            @if(filled($settings->business_address))<div>{{ $settings->business_address }}</div>@endif
            <div class="muted">
                {{ collect([$settings->contact_number ?? null, $settings->business_email ?? null])->filter()->implode(' · ') }}
            </div>
        </td>
        <td class="right">
            <div class="doc-title">Z-READING SUMMARY</div>
            <div class="strong">{{ $reading->reading_number }}</div>
            <div class="muted small">Amounts in {{ $settings->currency ?? 'PHP' }}</div>
        </td>
    </tr>
</table>
<div class="rule"></div>

<table class="meta">
    <tr>
        <td class="label">Branch</td><td>{{ $reading->branch?->name }}</td>
        <td class="label">Business date</td><td>{{ $reading->business_date?->format('l, M d, Y') }}</td>
    </tr>
    <tr>
        <td class="label">Prepared by</td><td>{{ $reading->preparer?->name ?? $reading->signature_name }}</td>
        <td class="label">Closed</td><td>{{ $reading->closer?->name ?? $reading->signature_name }}@if($reading->closed_at) · {{ $reading->closed_at->format('M d, Y h:i A') }}@endif</td>
    </tr>
</table>

{{-- Result --}}
<div class="gap">
    @if(! $reading->status)
        <div class="banner na">Over / (short): {{ $money($reading->over_short_amount) }} <span class="small muted">(closed before the 5-step closing)</span></div>
    @elseif($reading->status === 'balanced')
        <div class="banner ok">BALANCED: cash drawer, GCash wallet and deposit slip all match the system.</div>
    @else
        <div class="banner bad">WITH OVER / SHORT: {{ $offParts->implode(' · ') }}</div>
    @endif
</div>

@if(filled($reading->remarks))
    <table class="grid" style="margin-top:4px;"><tr><td><strong>Remarks:</strong> {{ $reading->remarks }}</td></tr></table>
@endif

{{-- Over / short --}}
<table class="grid gap block">
    <tr><th colspan="5" class="section">Over / Short Reconciliation</th></tr>
    <tr><th style="width:26%;">Account</th><th class="right">Expected (system)</th><th class="right">Actual (counted)</th><th class="right">Over / (Short)</th><th style="width:28%;">Note</th></tr>
    <tr>
        <td>Cash drawer</td>
        <td class="right">{{ $money($reading->expected_cash_drawer_amount) }}</td>
        <td class="right">{{ $money($reading->actual_cash_amount) }}</td>
        <td class="right">{!! $diff($reading->cash_diff) !!}</td>
        <td class="small muted">Physical cash count</td>
    </tr>
    <tr>
        <td>GCash wallet</td>
        <td class="right">{{ $money($reading->expected_gcash_amount) }}</td>
        <td class="right">{{ $money($reading->actual_gcash_amount) }}</td>
        <td class="right">{!! $diff($reading->gcash_diff) !!}</td>
        <td class="small muted">Balance shown in the GCash app</td>
    </tr>
    @if($reading->status)
        <tr>
            <td>Bank deposit (last night's bag)</td>
            @if($bagDue <= 0)
                <td class="right muted">—</td><td class="right muted">—</td><td class="right muted">—</td><td class="small muted">No bag to deposit</td>
            @elseif($reading->deposit_carried_over)
                <td class="right">{{ $money($bagDue) }}</td><td class="right muted">—</td><td class="right muted">—</td><td class="small muted">Not deposited; carried to tonight's bag</td>
            @else
                <td class="right">{{ $money($bagDue) }}</td>
                <td class="right">{{ $money($reading->deposit_slip_amount) }}</td>
                <td class="right">{!! $diff($reading->deposit_diff) !!}</td>
                <td class="small muted">Slip #{{ $reading->deposit_slip_ref }}</td>
            @endif
        </tr>
    @endif
    <tr class="grand">
        <td colspan="3">Net over / (short)</td>
        <td class="right">{!! $diff($reading->status ? $netDiff : $reading->over_short_amount) !!}</td>
        <td></td>
    </tr>
</table>

{{-- Sales and collections --}}
<table class="gap block">
    <tr>
        <td class="col" style="width:49%;">
            <table class="grid">
                <tr><th colspan="2" class="section">Today's Sales</th></tr>
                <tr><td>Job orders</td><td class="right strong">{{ number_format($sales['job_orders']) }}</td></tr>
                <tr><td>JO range</td><td class="right">{{ $details['first_job_order_number'] ? $details['first_job_order_number'].' – '.$details['last_job_order_number'] : '—' }}</td></tr>
                @foreach($categories as $category)
                    <tr><td class="muted">&nbsp;&nbsp;{{ $category['name'] }}</td><td class="right">{{ $money($category['amount']) }}</td></tr>
                @endforeach
                <tr class="sub"><td>Gross sales</td><td class="right">{{ $money($sales['total']) }}</td></tr>
                <tr><td>&nbsp;&nbsp;Paid in cash</td><td class="right">{{ $money($sales['cash']) }}</td></tr>
                <tr><td>&nbsp;&nbsp;Paid via GCash</td><td class="right">{{ $money($sales['gcash']) }}</td></tr>
                @if($showBankColumn)<tr><td>&nbsp;&nbsp;Paid via bank</td><td class="right">{{ $money($sales['bank']) }}</td></tr>@endif
                @if($sales['account'] > 0)<tr><td>&nbsp;&nbsp;Charged to account (PO / monthly)</td><td class="right">{{ $money($sales['account']) }}</td></tr>@endif
                <tr><td>&nbsp;&nbsp;Unpaid (receivable)</td><td class="right {{ $sales['unpaid'] > 0 ? 'short' : '' }}">{{ $money($sales['unpaid']) }}</td></tr>
                <tr>
                    <td colspan="2" class="small {{ $sales['matches'] ? 'muted' : 'short' }}">
                        {{ $sales['matches'] ? 'Sales check: payments + unpaid equal gross sales.' : 'Sales check: off by '.$money($sales['diff']).'. Report to the system administrator.' }}
                    </td>
                </tr>
            </table>
        </td>
        <td style="width:2%; border:0;"></td>
        <td class="col" style="width:49%;">
            <table class="grid">
                <tr><th colspan="{{ $showBankColumn ? 5 : 4 }}" class="section">Collections Received Today</th></tr>
                <tr><th>Source</th><th class="right">Cash</th><th class="right">GCash</th>@if($showBankColumn)<th class="right">Bank</th>@endif<th class="right">Total</th></tr>
                @foreach([["Today's job orders", $today], ['Older job orders', $old]] as [$label, $row])
                    <tr>
                        <td>{{ $label }}</td>
                        <td class="right">{{ $money($row['cash'] ?? 0) }}</td>
                        <td class="right">{{ $money($row['gcash'] ?? 0) }}</td>
                        @if($showBankColumn)<td class="right">{{ $money($row['bank'] ?? 0) }}</td>@endif
                        <td class="right strong">{{ $money(array_sum(array_intersect_key($row, array_flip(['cash', 'gcash', 'bank'])))) }}</td>
                    </tr>
                @endforeach
                <tr class="grand">
                    <td>Total received</td>
                    <td class="right">{{ $money(($today['cash'] ?? 0) + ($old['cash'] ?? 0)) }}</td>
                    <td class="right">{{ $money(($today['gcash'] ?? 0) + ($old['gcash'] ?? 0)) }}</td>
                    @if($showBankColumn)<td class="right">{{ $money(($today['bank'] ?? 0) + ($old['bank'] ?? 0)) }}</td>@endif
                    <td class="right">{{ $money($details['current_sales_payment_total'] + $details['previous_payment_total']) }}</td>
                </tr>
            </table>

            @if($oldPayments->isNotEmpty())
                <table class="grid" style="margin-top:6px;">
                    <tr><th colspan="4" class="section">Payments on Older Job Orders</th></tr>
                    <tr><th>JO #</th><th>Customer</th><th>Via</th><th class="right">Amount</th></tr>
                    @foreach($oldPayments as $payment)
                        <tr>
                            <td>{{ $payment['job_order_number'] }}</td>
                            <td>{{ $payment['customer_name'] }}</td>
                            <td>{{ strtoupper($payment['type']) }}@if($payment['reference_no']) <span class="muted small">#{{ $payment['reference_no'] }}</span>@endif</td>
                            <td class="right">{{ $money($payment['amount']) }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </td>
    </tr>
</table>

{{-- Cash and GCash flow --}}
<table class="gap block">
    <tr>
        <td class="col" style="width:49%;">
            <table class="grid">
                <tr><th colspan="2" class="section">Cash Drawer Flow</th></tr>
                <tr><td>Opening float</td><td class="right">{{ $money($reading->opening_float) }}</td></tr>
                <tr><td>Add: cash collections</td><td class="right">{{ $money($cashCollections) }}</td></tr>
                <tr><td>Add: cash in</td><td class="right">{{ $money($cashIn) }}</td></tr>
                <tr><td>Less: expenses paid from drawer</td><td class="right">({{ $money($storeCash) }})</td></tr>
                <tr><td>Less: cash out / bank deposits</td><td class="right">({{ $money($cashOut) }})</td></tr>
                <tr class="sub"><td>Expected cash drawer</td><td class="right">{{ $money($reading->expected_cash_drawer_amount) }}</td></tr>
                <tr><td>Cash counted</td><td class="right">{{ $money($reading->actual_cash_amount) }}</td></tr>
                <tr><td>Over / (short)</td><td class="right">{!! $diff($reading->cash_diff) !!}</td></tr>
                @if($reading->status)
                    <tr class="grand"><td>Float left for tomorrow</td><td class="right">{{ $money($reading->float_for_tomorrow) }}</td></tr>
                    <tr class="grand"><td>Deposit bag sealed</td><td class="right">{{ $money($reading->deposit_bag_amount) }}</td></tr>
                @endif
                @if($drawerChanged)
                    <tr><td colspan="2" class="small short">Records changed after closing: today's lines now add up to {{ $money($drawerNow) }}. The saved figure is shown.</td></tr>
                @endif
            </table>
        </td>
        <td style="width:2%; border:0;"></td>
        <td class="col" style="width:49%;">
            <table class="grid">
                <tr><th colspan="2" class="section">GCash Wallet Flow</th></tr>
                <tr><td>Opening balance (last Z)</td><td class="right">{{ $money($reading->gcash_opening) }}</td></tr>
                <tr><td>Add: GCash collections</td><td class="right">{{ $money($gcashCollections) }}</td></tr>
                @if($gcashFunding > 0)<tr><td>Add: owner funding</td><td class="right">{{ $money($gcashFunding) }}</td></tr>@endif
                <tr><td>Less: expenses paid via GCash</td><td class="right">({{ $money($gcashExpenses) }})</td></tr>
                @if($gcashRepayments > 0)<tr><td>Less: payables paid via GCash</td><td class="right">({{ $money($gcashRepayments) }})</td></tr>@endif
                @if((float) $reading->gcash_transfer_amount > 0)
                    <tr><td>Less: sent to bank <span class="muted small">#{{ $reading->gcash_transfer_ref }}</span></td><td class="right">({{ $money($reading->gcash_transfer_amount) }})</td></tr>
                    <tr><td>Less: transfer fee</td><td class="right">({{ $money($reading->gcash_transfer_fee) }})</td></tr>
                @endif
                <tr class="sub"><td>Expected GCash balance</td><td class="right">{{ $money($reading->expected_gcash_amount) }}</td></tr>
                <tr><td>Balance in GCash app</td><td class="right">{{ $money($reading->actual_gcash_amount) }}</td></tr>
                <tr><td>Over / (short)</td><td class="right">{!! $diff($reading->gcash_diff) !!}</td></tr>
                @if($gcashChanged)
                    <tr><td colspan="2" class="small short">Records changed after closing: today's lines now add up to {{ $money($gcashNow) }}. The saved figure is shown.</td></tr>
                @endif
            </table>
        </td>
    </tr>
</table>

{{-- Expenses and cash movements --}}
<table class="gap block">
    <tr>
        <td class="col" style="width:49%;">
            <table class="grid">
                <tr><th colspan="3" class="section">Expenses</th></tr>
                <tr><th>Expense</th><th>Paid via</th><th class="right">Amount</th></tr>
                @forelse($expenses as $expense)
                    <tr>
                        <td>{{ $expense['title'] }} <span class="muted small">{{ $expense['category'] }}</span></td>
                        <td>{{ strtoupper($expense['payment_method'] ?: 'cash') }} · {{ $expense['paid_from'] === 'owner' ? 'Owner' : 'Store' }}</td>
                        <td class="right">{{ $money($expense['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="center muted">No expenses recorded</td></tr>
                @endforelse
                <tr><td colspan="2">Store cash (from drawer)</td><td class="right">{{ $money($storeCash) }}</td></tr>
                <tr><td colspan="2">Store GCash</td><td class="right">{{ $money($gcashExpenses) }}</td></tr>
                @if($showBank)<tr><td colspan="2">Store bank</td><td class="right">{{ $money(data_get($details, 'expense_breakdown.store_bank', 0)) }}</td></tr>@endif
                <tr><td colspan="2">Owner-paid (not from shop money)</td><td class="right">{{ $money(data_get($details, 'expense_breakdown.owner', 0)) }}</td></tr>
                <tr class="grand"><td colspan="2">Total expenses</td><td class="right">{{ $money($expenses->sum('amount')) }}</td></tr>
            </table>
        </td>
        <td style="width:2%; border:0;"></td>
        <td class="col" style="width:49%;">
            <table class="grid">
                <tr><th colspan="3" class="section">Cash In / Cash Out</th></tr>
                <tr><th>Movement</th><th>Reference</th><th class="right">Amount</th></tr>
                @forelse($movements as $movement)
                    <tr>
                        <td>{{ $movement['label'] }}@if($movement['description']) <span class="muted small">{{ \Illuminate\Support\Str::limit($movement['description'], 40) }}</span>@endif</td>
                        <td>{{ $movement['reference_no'] ?: '—' }}</td>
                        <td class="right">{{ $movement['direction'] === 'in' ? '' : '(' }}{{ $money($movement['amount']) }}{{ $movement['direction'] === 'in' ? '' : ')' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="center muted">No cash in or cash out</td></tr>
                @endforelse
                <tr><td colspan="2">Total cash in</td><td class="right">{{ $money($cashIn) }}</td></tr>
                <tr class="grand"><td colspan="2">Total cash out (incl. bank deposits)</td><td class="right">({{ $money($cashOut) }})</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- Job orders --}}
<table class="grid gap">
    <thead>
        <tr><th colspan="{{ $showBankColumn ? 9 : 8 }}" class="section">Job Orders Today ({{ $orders->count() }})</th></tr>
        <tr>
            <th style="width:4%;">#</th><th style="width:15%;">JO #</th><th style="width:9%;">Time</th><th>Customer</th>
            <th class="right">Amount</th><th class="right">Cash</th><th class="right">GCash</th>@if($showBankColumn)<th class="right">Bank</th>@endif<th class="right">Unpaid</th>
        </tr>
    </thead>
    <tbody>
        @forelse($orders as $order)
            @php $paid = collect($order['payments'] ?? []); @endphp
            <tr>
                <td class="center">{{ $loop->iteration }}</td>
                <td>{{ $order['job_order_number'] }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($order['created_at'])->format('h:i A') }}</td>
                <td>{{ $order['customer_name'] }}</td>
                <td class="right">{{ $money($order['total']) }}</td>
                <td class="right">{{ ($v = $paid->where('type', 'cash')->sum('amount')) > 0 ? $money($v) : '' }}</td>
                <td class="right">{{ ($v = $paid->where('type', 'gcash')->sum('amount')) > 0 ? $money($v) : '' }}</td>
                @if($showBankColumn)<td class="right">{{ ($v = $paid->where('type', 'bank')->sum('amount')) > 0 ? $money($v) : '' }}</td>@endif
                <td class="right {{ (float) $order['balance'] > 0 ? 'short' : '' }}">{{ (float) $order['balance'] > 0 ? $money($order['balance']) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $showBankColumn ? 9 : 8 }}" class="center muted">No job orders today</td></tr>
        @endforelse
        <tr class="grand">
            <td colspan="4" class="right">TOTAL</td>
            <td class="right">{{ $money($details['daily_total_sales']) }}</td>
            <td class="right">{{ $money($today['cash'] ?? 0) }}</td>
            <td class="right">{{ $money($today['gcash'] ?? 0) }}</td>
            @if($showBankColumn)<td class="right">{{ $money($today['bank'] ?? 0) }}</td>@endif
            <td class="right">{{ $money($details['daily_unpaid_amount']) }}</td>
        </tr>
    </tbody>
</table>

{{-- Signatures --}}
<table class="block" style="margin-top:14px;">
    <tr>
        <td style="width:33%; padding:0 16px;"><div class="signature">{{ $reading->signature_name }}<br><span class="muted small">Prepared by</span></div></td>
        <td style="width:33%; padding:0 16px;"><div class="signature">{{ collect($signatories['branch_manager'] ?? [])->first() ?: ' ' }}<br><span class="muted small">Checked by</span></div></td>
        <td style="width:33%; padding:0 16px;"><div class="signature">&nbsp;<br><span class="muted small">Approved by</span></div></td>
    </tr>
</table>
</body>
</html>
