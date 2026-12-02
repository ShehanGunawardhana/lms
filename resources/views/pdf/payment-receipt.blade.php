<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Payment Receipt - {{ $receiptNumber }}</title>
    <style>
        @page {
            margin: 14mm 15mm;
            size: A4 portrait;
        }
        body {
            font-family: "Helvetica", "Arial", sans-serif;
            font-size: 9.5pt;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .receipt-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 18px 22px;
            background-color: #ffffff;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .inst-name {
            font-size: 14pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }
        .inst-sub {
            font-size: 8.5pt;
            color: #64748b;
            margin-top: 3px;
        }
        .badge-paid {
            display: inline-block;
            background-color: #ecfdf5;
            color: #047857;
            border: 1.5px solid #10b981;
            padding: 5px 12px;
            border-radius: 4px;
            font-size: 10pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }
        .receipt-meta {
            text-align: right;
        }
        .receipt-num {
            font-size: 11pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 6px;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .meta-grid td {
            width: 50%;
            vertical-align: top;
            padding: 8px 10px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .section-label {
            font-size: 7.5pt;
            text-transform: uppercase;
            font-weight: bold;
            color: #64748b;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
        }
        .detail-line {
            font-size: 9pt;
            margin: 3px 0;
            color: #0f172a;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            margin-bottom: 16px;
        }
        .items-table th {
            background-color: #0f172a;
            color: #ffffff;
            text-align: left;
            padding: 8px 10px;
            font-size: 8pt;
            text-transform: uppercase;
        }
        .items-table td {
            padding: 9px 10px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 9pt;
        }
        .text-right {
            text-align: right;
        }
        .totals-table {
            width: 48%;
            margin-left: 52%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 6px 8px;
            font-size: 9pt;
            border-bottom: 1px solid #e2e8f0;
        }
        .total-final td {
            border-top: 2px solid #0f172a;
            border-bottom: 2px solid #0f172a;
            font-size: 11pt;
            font-weight: bold;
            color: #0f172a;
            background-color: #f8fafc;
        }
        .footer {
            margin-top: 24px;
            padding-top: 10px;
            border-top: 1px dashed #cbd5e1;
            font-size: 8pt;
            color: #64748b;
            width: 100%;
        }
    </style>
</head>
<body>
    <div class="receipt-box">
        <table class="header-table">
            <tr>
                <td style="vertical-align: top;">
                    <div class="inst-name">{{ $institutionName }}</div>
                    @if (! empty($institutionAddress))
                        <div class="inst-sub">{{ $institutionAddress }}</div>
                    @endif
                    <div class="inst-sub" style="margin-top: 6px; font-weight: bold; color: #334155;">
                        {{ __('OFFICIAL FEE PAYMENT RECEIPT') }}
                    </div>
                </td>
                <td class="receipt-meta" style="vertical-align: top;">
                    <span class="badge-paid">{{ __('PAID & VERIFIED') }}</span>
                    <div class="receipt-num">{{ $receiptNumber }}</div>
                    <div class="inst-sub">{{ __('Issued') }}: {{ $issuedAt }}</div>
                </td>
            </tr>
        </table>

        <table class="meta-grid">
            <tr>
                <td>
                    <div class="section-label">{{ __('Received From') }}</div>
                    <div class="detail-line"><strong>{{ $studentName }}</strong></div>
                    <div class="detail-line">{{ __('Student ID') }}: {{ $studentCode }}</div>
                    <div class="detail-line">{{ __('Class') }}: {{ $classTitle }}</div>
                </td>
                <td>
                    <div class="section-label">{{ __('Payment Details') }}</div>
                    <div class="detail-line">{{ __('Billing Period') }}: <strong>{{ $billingMonth }}</strong></div>
                    <div class="detail-line">{{ __('Payment Reference') }}: {{ $referenceNo }}</div>
                    <div class="detail-line">{{ __('Verified By') }}: {{ $verifiedBy }}</div>
                </td>
            </tr>
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th>{{ __('Description') }}</th>
                    <th>{{ __('Billing Period') }}</th>
                    <th class="text-right">{{ __('Amount') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ __('Monthly Tuition Fee — :class', ['class' => $classTitle]) }}</td>
                    <td>{{ $billingMonth }}</td>
                    <td class="text-right">{{ number_format((float) $baseAmount, 2) }}</td>
                </tr>
                @if ((float) $discountAmount > 0)
                    <tr>
                        <td>{{ __('Approved Fee Concession / Discount') }}</td>
                        <td>{{ $billingMonth }}</td>
                        <td class="text-right" style="color: #059669;">-{{ number_format((float) $discountAmount, 2) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        <table class="totals-table">
            <tr>
                <td>{{ __('Gross Fee') }}</td>
                <td class="text-right">{{ number_format((float) $baseAmount, 2) }}</td>
            </tr>
            @if ((float) $discountAmount > 0)
                <tr>
                    <td>{{ __('Concessions & Discounts') }}</td>
                    <td class="text-right" style="color: #059669;">-{{ number_format((float) $discountAmount, 2) }}</td>
                </tr>
            @endif
            <tr class="total-final">
                <td>{{ __('Total Paid') }}</td>
                <td class="text-right">{{ number_format((float) $paidAmount, 2) }}</td>
            </tr>
        </table>

        @if (! empty($notes))
            <div style="margin-top: 14px; font-size: 8.5pt; color: #475569;">
                <strong>{{ __('Notes:') }}</strong> {{ $notes }}
            </div>
        @endif

        <table class="footer">
            <tr>
                <td>
                    {{ __('Payment ID: #:id | Slip Uploaded: :submitted', ['id' => $paymentId, 'submitted' => $submittedAt]) }}
                </td>
                <td class="text-right">
                    {{ __('Computer-generated official receipt. No physical signature required.') }}
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
