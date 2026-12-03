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
            padding: 5px 8px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        table.report-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-top">
            <div class="header-left">
                <div class="inst-name">{{ $institutionName }}</div>
                <h1 class="report-title">{{ $title }}</h1>
                <div class="meta-line">{{ __('Period:') }} {{ $periodLabel }}</div>
            </div>
            <div class="header-right">
                <div>{{ __('Generated:') }} {{ $generatedAt }}</div>
            </div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Transactions') }}</div>
            <div class="kpi-value">{{ $summary['total_transactions'] ?? 0 }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Total Copies') }}</div>
            <div class="kpi-value">{{ $summary['total_copies'] ?? 0 }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Initial Copies') }}</div>
            <div class="kpi-value">{{ $summary['initial_copies'] ?? 0 }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Reprints Used') }}</div>
            <div class="kpi-value">{{ $summary['reprint_copies'] ?? 0 }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Students Served') }}</div>
            <div class="kpi-value">{{ $summary['unique_students'] ?? 0 }}</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">{{ __('Materials Printed') }}</div>
            <div class="kpi-value">{{ $summary['unique_materials'] ?? 0 }}</div>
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
                    <td colspan="{{ count($headings) }}">{{ __('No printing activity records found for this period.') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
