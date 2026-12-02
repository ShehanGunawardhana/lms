<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ $title }}</title>
    <style>
        @page {
            margin: 14mm 12mm;
            size: A4 landscape;
        }
        body {
            font-family: "Helvetica", "Arial", sans-serif;
            font-size: 9pt;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-top {
            display: table;
            width: 100%;
        }
        .header-left {
            display: table-cell;
            vertical-align: bottom;
        }
        .header-right {
            display: table-cell;
            vertical-align: bottom;
            text-align: right;
            font-size: 8pt;
            color: #475569;
        }
        .inst-name {
            font-size: 9pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #4f46e5;
            font-weight: bold;
        }
        .report-title {
            font-size: 16pt;
            font-weight: bold;
            color: #0f172a;
            margin: 2px 0 0 0;
        }
        .meta-line {
            font-size: 8pt;
            color: #475569;
            margin-top: 4px;
        }
        .kpi-grid {
            display: table;
            width: 100%;
            margin-bottom: 12px;
            border-collapse: separate;
            border-spacing: 6px 0;
        }
        .kpi-card {
            display: table-cell;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px 8px;
            width: 16.66%;
        }
        .kpi-label {
            font-size: 7pt;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
        }
        .kpi-value {
            font-size: 11pt;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
        }
        table.report-table th {
            background-color: #0f172a;
            color: #ffffff;
            text-align: left;
            padding: 6px 8px;
            font-size: 7.5pt;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        table.report-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        table.report-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .footer {
            margin-top: 12px;
            font-size: 7.5pt;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-top">
            <div class="header-left">
                <div class="inst-name">{{ $institutionName }}</div>
                <div class="report-title">{{ $title }}</div>
            </div>
            <div class="header-right">
                <div>{{ __('Generated') }}: {{ $generatedAt }}</div>
                <div>{{ __('Billing Month') }}: {{ $periodLabel }}</div>
            </div>
        </div>
        @if (! empty($filterSummary))
            <div class="meta-line">{{ __('Filters') }}: {{ $filterSummary }}</div>
        @endif
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Expected Net') }}</div>
            <div class="kpi-value">{{ number_format((float) ($summary['expected_net_total'] ?? 0), 2) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Collected') }}</div>
            <div class="kpi-value" style="color: #059669;">{{ number_format((float) ($summary['collected_total'] ?? 0), 2) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Pending Review') }}</div>
            <div class="kpi-value" style="color: #d97706;">{{ number_format((float) ($summary['pending_total'] ?? 0), 2) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Outstanding Due') }}</div>
            <div class="kpi-value" style="color: #e11d48;">{{ number_format((float) ($summary['outstanding_total'] ?? 0), 2) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Discounts Granted') }}</div>
            <div class="kpi-value" style="color: #4f46e5;">{{ number_format((float) ($summary['discount_total'] ?? 0), 2) }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Recovery Rate') }}</div>
            <div class="kpi-value">{{ number_format((float) ($summary['collection_rate'] ?? 0), 1) }}%</div>
        </div>
    </div>

    <table class="report-table">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings) }}" style="text-align: center; padding: 16px; color: #64748b;">
                        {{ __('No financial records match the selected filters.') }}
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        {{ __('Confidential Financial Report — Monthly Fee Collection & Recovery') }}
    </div>
</body>
</html>
