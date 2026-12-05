<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payslip - {{ $employee?->emp_code }} - {{ $payRun->run_code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 20px; }
        .header { border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; }
        .header-table { width: 100%; border-collapse: collapse; }
        .company-name { font-size: 17px; font-weight: bold; color: #1e3a8a; }
        .company-meta { font-size: 9.5px; color: #4b5563; margin-top: 2px; line-height: 1.4; }
        .subtitle { font-size: 11px; color: #374151; margin-top: 4px; font-weight: 600; }
        .meta-table, .pay-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta-table td { padding: 4px 6px; border: 1px solid #d1d5db; font-size: 10px; }
        .meta-label { font-weight: bold; background: #f3f4f6; width: 18%; }
        .pay-table th { background: #1e3a8a; color: #ffffff; padding: 6px; text-align: left; font-size: 10px; }
        .pay-table td { padding: 5px 6px; border: 1px solid #d1d5db; font-size: 10px; }
        .text-right { text-align: right; }
        .total-row td { font-weight: bold; background: #f3f4f6; }
        .net-box { background: #eff6ff; border: 1px solid #93c5fd; padding: 10px; margin-top: 10px; font-size: 13px; font-weight: bold; color: #1e3a8a; }
        .signatory-box { margin-top: 18px; text-align: right; font-size: 10px; color: #1f2937; }
        .footer { margin-top: 18px; font-size: 9px; color: #6b7280; text-align: center; border-top: 1px solid #e5e7eb; padding-top: 8px; }
    </style>
</head>
<body>
    @php
        $company = $employee?->company ?? $payRun->payGroup?->company;
        $disk = config('hrms.storage_disk', 'local');
        $logoDataUri = null;
        if ($company?->logo_path && \Illuminate\Support\Facades\Storage::disk($disk)->exists($company->logo_path)) {
            $rawLogo = \Illuminate\Support\Facades\Storage::disk($disk)->get($company->logo_path);
            $extLogo = strtolower(pathinfo($company->logo_path, PATHINFO_EXTENSION) ?: 'png');
            $logoDataUri = 'data:image/' . ($extLogo === 'jpg' ? 'jpeg' : $extLogo) . ';base64,' . base64_encode($rawLogo);
        }
        $sigDataUri = null;
        if ($company?->signature_path && \Illuminate\Support\Facades\Storage::disk($disk)->exists($company->signature_path)) {
            $rawSig = \Illuminate\Support\Facades\Storage::disk($disk)->get($company->signature_path);
            $extSig = strtolower(pathinfo($company->signature_path, PATHINFO_EXTENSION) ?: 'png');
            $sigDataUri = 'data:image/' . ($extSig === 'jpg' ? 'jpeg' : $extSig) . ';base64,' . base64_encode($rawSig);
        }
        $companyTitle = $company?->legal_name ?: ($company?->name ?: config('app.name', 'SignageFlow'));
        $addressLine = collect([$company?->address, $company?->city, $company?->state_name, $company?->pin_code])->filter()->implode(', ');
        $regParts = collect([
            $company?->pan ? 'PAN: ' . $company->pan : null,
            $company?->tan ? 'TAN: ' . $company->tan : null,
            $company?->pf_establishment_code ? 'PF Code: ' . $company->pf_establishment_code : null,
            $company?->esi_employer_code ? 'ESI Code: ' . $company->esi_employer_code : null,
        ])->filter()->implode(' | ');
    @endphp

    <div class="header">
        <table class="header-table">
            <tr>
                @if($logoDataUri)
                    <td style="width: 72px; vertical-align: top;">
                        <img src="{{ $logoDataUri }}" alt="Logo" style="max-height: 48px; max-width: 66px;" />
                    </td>
                @endif
                <td style="vertical-align: top;">
                    <div class="company-name">{{ $companyTitle }} — Payslip</div>
                    @if($addressLine)
                        <div class="company-meta">{{ $addressLine }}</div>
                    @endif
                    @if($regParts)
                        <div class="company-meta">{{ $regParts }}</div>
                    @endif
                    <div class="subtitle">
                        Pay Period: {{ $payRun->period_start?->format('d M Y') }} to {{ $payRun->period_end?->format('d M Y') }}
                        | Run Code: {{ $payRun->run_code }}
                        | Frequency: {{ ucfirst($payRun->pay_frequency ?? 'monthly') }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Employee Code</td>
            <td>{{ $employee?->emp_code ?? '-' }}</td>
            <td class="meta-label">Employee Name</td>
            <td>{{ $employee?->full_name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Department</td>
            <td>{{ $employee?->department?->name ?? '-' }}</td>
            <td class="meta-label">Designation</td>
            <td>{{ $employee?->designation?->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Payable Days</td>
            <td>{{ number_format((float) $item->payable_days, 2) }}</td>
            <td class="meta-label">LOP Days / OT Hrs</td>
            <td>{{ number_format((float) $item->lop_days, 2) }} / {{ number_format((float) $item->ot_hours, 2) }}</td>
        </tr>
        <tr>
            <td class="meta-label">Bank Account</td>
            <td>{{ $employee?->bank_account_no ? 'XXXX' . substr($employee->bank_account_no, -4) : '-' }}</td>
            <td class="meta-label">UAN / ESIC</td>
            <td>{{ $employee?->uan_number ?? '-' }} / {{ $employee?->esic_number ?? '-' }}</td>
        </tr>
    </table>

    @php
        $earnings = collect($item->earnings_json ?? [])->map(fn ($v) => is_array($v) ? ($v['amount'] ?? 0) : $v)->toArray();
        $deductions = collect($item->deductions_json ?? [])->map(fn ($v) => is_array($v) ? ($v['amount'] ?? 0) : $v)->toArray();
        if ($item->claim_reimbursement_amount > 0) {
            $earnings['E-Claims Reimbursement'] = $item->claim_reimbursement_amount;
        }
        if ($item->attendance_allowance_amount > 0) {
            $earnings['Attendance Allowance'] = $item->attendance_allowance_amount;
        }
        if ($item->arrear_amount > 0) {
            $earnings['Arrears'] = $item->arrear_amount;
        }
        if ($item->fnf_settlement_amount > 0) {
            $earnings['FnF Settlement'] = $item->fnf_settlement_amount;
        }
        if ($item->epf_employee > 0) {
            $deductions['EPF (Employee)'] = $item->epf_employee;
        }
        if ($item->esic_employee > 0) {
            $deductions['ESIC (Employee)'] = $item->esic_employee;
        }
        if ($item->pt_amount > 0) {
            $deductions['Professional Tax (PT)'] = $item->pt_amount;
        }
        if ($item->lwf_amount > 0) {
            $deductions['LWF'] = $item->lwf_amount;
        }
        if ($item->tds_amount > 0) {
            $deductions['TDS'] = $item->tds_amount;
        }
        if ($item->loan_emi_amount > 0) {
            $deductions['Loan EMI'] = $item->loan_emi_amount;
        }
        $eKeys = array_keys($earnings);
        $dKeys = array_keys($deductions);
        $rows = max(count($eKeys), count($dKeys), 1);
    @endphp

    <table class="pay-table">
        <thead>
            <tr>
                <th style="width: 32%;">Earnings</th>
                <th style="width: 18%;" class="text-right">Amount (&#8377;)</th>
                <th style="width: 32%;">Deductions</th>
                <th style="width: 18%;" class="text-right">Amount (&#8377;)</th>
            </tr>
        </thead>
        <tbody>
            @for($i = 0; $i < $rows; $i++)
                @php
                    $ek = $eKeys[$i] ?? null;
                    $dk = $dKeys[$i] ?? null;
                @endphp
                <tr>
                    <td>{{ $ek ?? '' }}</td>
                    <td class="text-right">{{ $ek !== null ? number_format((float) $earnings[$ek], 2) : '' }}</td>
                    <td>{{ $dk ?? '' }}</td>
                    <td class="text-right">{{ $dk !== null ? number_format((float) $deductions[$dk], 2) : '' }}</td>
                </tr>
            @endfor
            <tr class="total-row">
                <td>Gross Earnings</td>
                <td class="text-right">{{ number_format((float) $item->gross_earnings, 2) }}</td>
                <td>Total Deductions</td>
                <td class="text-right">{{ number_format((float) $item->total_deductions, 2) }}</td>
            </tr>
        </tbody>
    </table>

    @if(!empty($item->employer_contributions_json))
        <table class="meta-table">
            <tr>
                <td class="meta-label">Employer Contributions</td>
                <td>
                    @foreach($item->employer_contributions_json as $k => $v)
                        {{ $k }}: &#8377;{{ number_format((float) $v, 2) }}@if(!$loop->last) | @endif
                    @endforeach
                </td>
            </tr>
        </table>
    @endif

    <div class="net-box">
        Net Payable: &#8377;{{ number_format((float) $item->net_wages, 2) }}
    </div>

    @if($company?->authorised_signatory_name)
        <div class="signatory-box">
            @if($sigDataUri)
                <div style="margin-bottom: 4px;">
                    <img src="{{ $sigDataUri }}" alt="Signature" style="max-height: 40px;" />
                </div>
            @endif
            <div><strong>{{ $company->authorised_signatory_name }}</strong></div>
            @if($company->signatory_designation)
                <div style="color: #4b5563;">{{ $company->signatory_designation }}</div>
            @endif
            <div style="color: #6b7280; font-size: 9px;">Authorised Signatory</div>
        </div>
    @endif

    <div class="footer">
        This is a computer-generated payslip from {{ $companyTitle }} (SignageFlow HRMS).
    </div>
</body>
</html>
