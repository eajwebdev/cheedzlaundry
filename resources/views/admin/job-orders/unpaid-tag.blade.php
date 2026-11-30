<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $order->job_order_number }} Unpaid Tag</title>
    {{-- Self-contained so it prints the same from the hidden print frame. --}}
    <style>
        @page { size: 58mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1f4; color: #000; font-family: Arial, Helvetica, sans-serif; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; max-width: 58mm; margin: 12px auto 8px; }
        .toolbar button { height: 34px; padding: 0 14px; border: 0; border-radius: 6px; background: #0875b8; color: #fff; font-size: 13px; font-weight: 600; cursor: pointer; }
        .tag { width: 52mm; margin: 0 auto 16px; padding: 1.5mm 2mm; background: #fff; border: 1px dashed #999; }
        .banner { margin: 0 0 1.5mm; padding: 1mm 0; border: 2px solid #000; font-size: 15px; font-weight: 800; letter-spacing: 2px; text-align: center; }
        .jo { font-size: 14px; font-weight: 800; letter-spacing: 0.5px; text-align: center; word-break: break-all; }
        .name { margin-top: 1.5mm; font-size: 13px; font-weight: 700; text-align: center; word-break: break-word; }
        .rule { border-top: 1px dashed #000; margin: 1.5mm 0; }
        .balance-label { font-size: 10px; font-weight: 700; text-align: center; text-transform: uppercase; }
        .balance { font-size: 22px; font-weight: 800; text-align: center; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .tag { border: 0; margin: 0; width: 52mm; position: relative; left: calc(-7mm - 5px); }
        }
    </style>
</head>
<body>
@php
    $currency = $settings?->currency ?? 'PHP';
    $money = fn ($amount) => $currency.' '.number_format((float) $amount, 2);
@endphp
    <div class="toolbar"><button type="button" onclick="window.print()">Print</button></div>

    {{-- Short on purpose: just what staff need to match the bag and collect. --}}
    <div class="tag">
        <div class="banner">UNPAID</div>
        <div class="jo">{{ $order->job_order_number }}</div>
        <div class="name">{{ $order->customer?->name ?? 'Walk-in customer' }}</div>
        <div class="rule"></div>
        <div class="balance-label">Balance</div>
        <div class="balance">{{ $money($order->balance) }}</div>
    </div>
</body>
</html>
