<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ __('Printable ID Badge Sheet - :code', ['code' => $student->student_code]) }}</title>
    <style>
        @page {
            margin: 12mm 15mm;
            size: a4 portrait;
        }
        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: "Helvetica", "Arial", sans-serif;
            font-size: 8pt;
            color: #1e293b;
            background-color: #ffffff;
        }
        .sheet-header {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 3mm;
            margin-bottom: 6mm;
        }
        .sheet-title {
            font-size: 14pt;
            font-weight: bold;
            color: #0f172a;
        }
        .sheet-subtitle {
            font-size: 8pt;
            color: #64748b;
            margin-top: 1mm;
        }
        .instruction-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 2mm;
            padding: 3mm 4mm;
            margin-bottom: 8mm;
            font-size: 7.5pt;
            color: #475569;
            line-height: 1.4;
        }
        .cut-area {
            margin: 0 auto;
            width: 172mm;
            border: 1px dashed #94a3b8;
            padding: 2mm;
            background-color: #fafafa;
        }
        .cut-label {
            font-size: 6.5pt;
            color: #94a3b8;
            text-transform: uppercase;
            text-align: center;
            margin-bottom: 2mm;
            letter-spacing: 0.5px;
        }
        .cards-table {
            width: 100%;
            border-collapse: collapse;
        }
        .card-cell {
            width: 50%;
            vertical-align: top;
            padding: 0 1.5mm;
        }
        .card-frame {
            width: 83mm;
            height: 52mm;
            border: 1px solid #cbd5e1;
            border-radius: 3.5mm;
            overflow: hidden;
            position: relative;
            background-color: #ffffff;
        }
        .header-bar {
            background-color: #0f172a;
            color: #ffffff;
            padding: 2.2mm 3mm;
            border-bottom: 2px solid #3b82f6;
        }
        .institution-name {
            font-size: 7.5pt;
            font-weight: bold;
            letter-spacing: 0.3px;
            text-transform: uppercase;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #ffffff;
        }
        .card-type {
            font-size: 5.5pt;
            font-weight: bold;
            color: #38bdf8;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-top: 0.5mm;
        }
        .body-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 2.5mm;
            padding: 0 2.5mm;
        }
        .photo-cell {
            width: 22mm;
            vertical-align: top;
            text-align: center;
        }
        .photo-img {
            width: 20mm;
            height: 24mm;
            object-fit: cover;
            border-radius: 2mm;
            border: 1.5px solid #94a3b8;
        }
        .photo-placeholder {
            width: 20mm;
            height: 24mm;
            border-radius: 2mm;
            background-color: #e2e8f0;
            border: 1.5px dashed #94a3b8;
            text-align: center;
            vertical-align: middle;
            line-height: 24mm;
        }
        .photo-initials {
            font-size: 9pt;
            font-weight: bold;
            color: #475569;
        }
        .info-cell {
            vertical-align: top;
            padding-left: 2.5mm;
            padding-right: 2mm;
        }
        .student-name {
            font-size: 8pt;
            font-weight: bold;
            color: #0f172a;
            line-height: 1.1;
            margin-bottom: 1mm;
            max-height: 6mm;
            overflow: hidden;
        }
        .student-code-badge {
            display: inline-block;
            font-family: "Courier New", Courier, monospace;
            font-size: 6.5pt;
            font-weight: bold;
            color: #1e40af;
            background-color: #dbeafe;
            padding: 0.5mm 1.5mm;
            border-radius: 1mm;
            border: 0.5px solid #bfdbfe;
            margin-bottom: 1.5mm;
        }
        .field-label {
            font-size: 4.8pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.2px;
            margin-top: 1mm;
        }
        .field-value {
            font-size: 5.8pt;
            color: #1e293b;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 32mm;
        }
        .qr-cell {
            width: 21mm;
            vertical-align: top;
            text-align: center;
        }
        .qr-wrapper {
            display: inline-block;
            padding: 1mm;
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 1.5mm;
        }
        .qr-img {
            width: 17mm;
            height: 17mm;
            display: block;
        }
        .qr-caption {
            font-size: 4.5pt;
            font-weight: bold;
            color: #0284c7;
            text-transform: uppercase;
            margin-top: 0.8mm;
            letter-spacing: 0.3px;
        }
        .footer-bar {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background-color: #f8fafc;
            border-top: 1px solid #e2e8f0;
            padding: 1mm 3mm;
            font-size: 4.5pt;
            color: #64748b;
        }
        .footer-left {
            float: left;
            font-weight: bold;
        }
        .footer-right {
            float: right;
            color: #94a3b8;
        }
        .back-content {
            padding: 2.5mm 3.5mm;
        }
        .back-title {
            font-size: 6.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0f172a;
            border-bottom: 1.5px solid #3b82f6;
            padding-bottom: 1mm;
            margin-bottom: 2mm;
        }
        .terms-text {
            font-size: 4.8pt;
            line-height: 1.35;
            color: #334155;
            margin-bottom: 2mm;
        }
        .emergency-box {
            background-color: #fef2f2;
            border: 0.5px solid #fecaca;
            border-radius: 1.5mm;
            padding: 1.5mm 2mm;
            margin-bottom: 2mm;
        }
        .emergency-title {
            font-size: 5pt;
            font-weight: bold;
            color: #991b1b;
            text-transform: uppercase;
            margin-bottom: 0.5mm;
        }
        .emergency-info {
            font-size: 5.2pt;
            color: #7f1d1d;
        }
        .signature-table {
            width: 100%;
            margin-top: 1.5mm;
            border-collapse: collapse;
        }
        .signature-line {
            border-bottom: 1px solid #94a3b8;
            height: 4mm;
        }
        .signature-label {
            font-size: 4.5pt;
            color: #64748b;
            text-align: center;
            padding-top: 0.5mm;
        }
    </style>
</head>
<body>
    <div class="sheet-header">
        <div class="sheet-title">{{ $institutionName }}</div>
        <div class="sheet-subtitle">{{ __('Official Student Identification Badge Sheet (§7.3)') }} &bull; {{ __('Academic Year :year', ['year' => $academicYear]) }}</div>
    </div>

    <div class="instruction-box">
        <strong>{{ __('Printing & Assembly Instructions:') }}</strong><br/>
        1. {{ __('Print this page at 100% scale (no scaling / do not fit to page) on heavy cardstock (180–250 gsm).') }}<br/>
        2. {{ __('Cut along the outer dashed guideline with scissors or a precision paper cutter.') }}<br/>
        3. {{ __('Fold down the vertical center dividing line to pair Front and Back, or place back-to-back inside a standard CR80 badge pouch.') }}
    </div>

    <div class="cut-area">
        <div class="cut-label">&mdash;&mdash; {{ __('Cut along dashed border &bull; Fold down middle') }} &mdash;&mdash;</div>

        <table class="cards-table">
            <tr>
                <!-- FRONT SIDE -->
                <td class="card-cell" style="border-right: 1px dashed #3b82f6;">
                    <div class="card-frame">
                        <div class="header-bar">
                            <div class="institution-name">{{ $institutionName }}</div>
                            <div class="card-type">{{ __('Student Identity Pass') }} &bull; {{ $academicYear }}</div>
                        </div>

                        <table class="body-table">
                            <tr>
                                <td class="photo-cell">
                                    @if ($photoDataUri)
                                        <img src="{{ $photoDataUri }}" class="photo-img" alt="{{ $student->full_name }}" />
                                    @else
                                        <div class="photo-placeholder">
                                            <span class="photo-initials">{{ $initials }}</span>
                                        </div>
                                    @endif
                                </td>

                                <td class="info-cell">
                                    <div class="student-name">{{ $student->full_name }}</div>
                                    <div class="student-code-badge">{{ $student->student_code }}</div>

                                    <div class="field-label">{{ __('Enrolled Class') }}</div>
                                    <div class="field-value">{{ $enrolledClass }}</div>

                                    @if ($bloodGroup)
                                        <div class="field-label">{{ __('Blood Group') }}</div>
                                        <div class="field-value">{{ $bloodGroup }}</div>
                                    @else
                                        <div class="field-label">{{ __('Date of Birth') }}</div>
                                        <div class="field-value">{{ $student->dob?->format('d M Y') ?? 'N/A' }}</div>
                                    @endif
                                </td>

                                <td class="qr-cell">
                                    <div class="qr-wrapper">
                                        <img src="{{ $qrDataUri }}" class="qr-img" alt="QR Attendance Code" />
                                    </div>
                                    <div class="qr-caption">{{ __('Scan for Attendance') }}</div>
                                </td>
                            </tr>
                        </table>

                        <div class="footer-bar">
                            <div class="footer-left">{{ __('Card Version :v', ['v' => $cardVersion]) }} &bull; {{ __('Status: Active') }}</div>
                            <div class="footer-right">{{ $issueDate }}</div>
                            <div style="clear: both;"></div>
                        </div>
                    </div>
                </td>

                <!-- BACK SIDE -->
                <td class="card-cell">
                    <div class="card-frame">
                        <div class="back-content">
                            <div class="back-title">{{ __('Identity Card Terms & Information') }}</div>

                            <div class="terms-text">
                                &bull; {{ __('This card is the official property of :institution.', ['institution' => $institutionName]) }}<br/>
                                &bull; {{ __('Must be carried at all times on campus premises and presented for attendance scanning.') }}<br/>
                                &bull; {{ __('Non-transferable. Lost or damaged cards must be reported immediately to administration.') }}
                            </div>

                            <div class="emergency-box">
                                <div class="emergency-title">{{ __('Emergency Contact') }}</div>
                                <div class="emergency-info">
                                    <strong>{{ $emergencyContactName }}</strong> ({{ $emergencyContactRelation }})<br/>
                                    {{ __('Tel:') }} {{ $emergencyContactPhone }}
                                </div>
                            </div>

                            <table class="signature-table">
                                <tr>
                                    <td style="width: 50%; vertical-align: top; padding-right: 3mm;">
                                        <div class="terms-text" style="font-size: 4.5pt; color: #64748b; margin-bottom: 0;">
                                            {{ __('Return address:') }}<br/>
                                            {{ $institutionAddress }}
                                        </div>
                                    </td>
                                    <td style="width: 50%; vertical-align: bottom;">
                                        <div class="signature-line"></div>
                                        <div class="signature-label">{{ __('Authorized Institution Signature') }}</div>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="footer-bar">
                            <div class="footer-left">{{ $student->student_code }}</div>
                            <div class="footer-right">{{ __('Campus Security & Attendance Pass') }}</div>
                            <div style="clear: both;"></div>
                        </div>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div style="margin-top: 10mm; font-size: 7pt; color: #94a3b8; text-align: center;">
        {{ __('Generated on :date by :app &bull; Student Reference :code', ['date' => now()->format('Y-m-d H:i:s'), 'app' => config('app.name'), 'code' => $student->student_code]) }}
    </div>
</body>
</html>
