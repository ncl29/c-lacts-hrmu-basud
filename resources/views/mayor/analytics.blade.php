@extends('layouts.app')

@section('title', 'Employee Analytics & Summary Report - C-LACTS HRMU Basud')

@section('content')
<style>
    .print-colgroup {
        display: none;
    }
    @media print {
        .print-colgroup {
            display: table-column-group !important;
        }
        @page {
            size: letter portrait;
            margin: 10mm 12mm;
        }
        *, *::before, *::after {
            box-sizing: border-box !important;
        }
        html,
        html.h-full,
        body,
        body.min-h-screen {
            background: #ffffff !important;
            color: #0f172a !important;
            font-size: 10px !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
            overflow-x: visible !important;
            overflow-y: visible !important;
            scrollbar-gutter: auto !important;
            display: block !important;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        #clactsAppShell,
        #mainContentColumn,
        main#clactsLiveMain,
        #clactsPageContent,
        #mayorAnalyticsContentRegion {
            display: block !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            max-height: none !important;
            overflow: visible !important;
            overflow-x: visible !important;
            overflow-y: visible !important;
            background: transparent !important;
        }
        #mainAppHeader,
        #sidePanel,
        #sidePanelBackdrop,
        footer,
        button[onclick="openAcronymsLegendModal()"],
        #acronymsLegendModal,
        .no-print {
            display: none !important;
        }
        .print-report-section {
            width: 100% !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            border: 1px solid #475569 !important;
            margin-bottom: 10px !important;
            overflow: visible !important;
        }
        .print-table-wrap {
            width: 100% !important;
            overflow: visible !important;
        }
        .print-table {
            width: 100% !important;
            table-layout: fixed !important;
            border-collapse: collapse !important;
        }
        .print-table th,
        .print-table td {
            border: 1px solid #cbd5e1 !important;
            padding: 4px 5px !important;
            font-size: 9.5px !important;
            line-height: 1.3 !important;
            white-space: normal !important;
            overflow-wrap: break-word !important;
            word-wrap: break-word !important;
            vertical-align: middle !important;
        }
        .print-table thead {
            display: table-header-group;
        }
        .print-table thead th {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            border-bottom: 1.5px solid #334155 !important;
            font-weight: 700 !important;
            font-size: 8.5px !important;
        }
        .print-table tfoot {
            display: table-row-group;
        }
        .print-table tfoot td {
            background-color: #f8fafc !important;
            border-top: 1.5px solid #334155 !important;
            font-weight: 700 !important;
        }
        .print-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .print-avoid-break {
            break-inside: avoid;
            page-break-inside: avoid;
        }
    }
</style>
<div class="space-y-6">

    <!-- Page Header & Report Actions -->
    <div class="bg-white rounded-xl p-4 sm:p-6 border border-slate-200 shadow-xs space-y-4 no-print">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-gov-50 text-gov-700 border border-gov-200 flex items-center justify-center shrink-0">
                    <i class="ph-bold ph-chart-bar text-xl"></i>
                </div>
                <div class="min-w-0">
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900 truncate">Employee Analytics &amp; Report</h1>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a
                    id="mayorExportCsvBtn"
                    href="{{ route('mayor.analytics.export', request()->query()) }}"
                    class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 rounded-lg text-xs font-semibold transition cursor-pointer min-h-10"
                >
                    <i class="ph ph-file-csv text-base"></i>
                    <span>Export CSV</span>
                </a>
                <button
                    type="button"
                    onclick="window.print()"
                    class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-gov-700 hover:bg-gov-800 text-white rounded-lg text-xs font-semibold shadow-xs transition cursor-pointer min-h-10"
                >
                    <i class="ph ph-printer text-base"></i>
                    <span>Print Report</span>
                </button>
            </div>
        </div>

        <!-- Filters -->
        <form id="mayorAnalyticsFilterForm" method="GET" action="{{ route('mayor.analytics.index') }}" onsubmit="event.preventDefault(); applyMayorAnalyticsFilters();" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 pt-4 border-t border-slate-100">
            <div class="lg:col-span-2">
                <label for="year" class="block text-xs font-semibold text-slate-600 mb-1">Year</label>
                <select id="year" name="year" onchange="applyMayorAnalyticsFilters()" class="w-full text-xs sm:text-sm font-semibold text-slate-800 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-gov-600 min-h-10">
                    <option value="all" {{ $selectedYear === 'all' ? 'selected' : '' }}>All Years</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" {{ (string)$selectedYear === (string)$yr ? 'selected' : '' }}>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="month" class="block text-xs font-semibold text-slate-600 mb-1">Month</label>
                <select id="month" name="month" onchange="applyMayorAnalyticsFilters()" class="w-full text-xs sm:text-sm font-semibold text-slate-800 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-gov-600 min-h-10">
                    <option value="">Full Year</option>
                    @foreach(range(1, 12) as $m)
                        <option value="{{ $m }}" {{ (string)$selectedMonth === (string)$m ? 'selected' : '' }}>
                            {{ \Carbon\Carbon::create()->month($m)->format('F') }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-4">
                <label for="office_id" class="block text-xs font-semibold text-slate-600 mb-1">Office / Department</label>
                <select id="office_id" name="office_id" onchange="applyMayorAnalyticsFilters()" class="w-full text-xs sm:text-sm font-semibold text-slate-800 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-gov-600 min-h-10">
                    <option value="">All Municipal Offices</option>
                    @foreach($offices as $off)
                        <option value="{{ $off->office_id }}" {{ (string)$selectedOfficeId === (string)$off->office_id ? 'selected' : '' }}>
                            {{ $off->office_name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-4 flex items-end gap-2">
                <div class="flex-1 min-w-0">
                    <label for="search" class="block text-xs font-semibold text-slate-600 mb-1">Search Employee</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Name, ID, or position..."
                        class="w-full text-xs sm:text-sm text-slate-800 bg-white border border-slate-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-gov-600 min-h-10"
                    >
                </div>
                <button type="submit" class="px-4 py-2 bg-gov-700 hover:bg-gov-800 text-white rounded-lg text-xs font-semibold transition cursor-pointer min-h-10 shrink-0">
                    Filter
                </button>
                <button
                    type="button"
                    id="mayorFilterResetBtn"
                    onclick="resetMayorAnalyticsFilters()"
                    class="{{ ($selectedMonth !== '' || $selectedOfficeId !== '' || $search !== '' || $selectedYear === 'all') ? '' : 'hidden' }} px-3 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-semibold transition min-h-10 inline-flex items-center shrink-0 cursor-pointer"
                >
                    Reset
                </button>
            </div>
        </form>
    </div>

    <div id="mayorAnalyticsContentRegion" class="space-y-6 transition-opacity duration-150">
        <!-- Print-Only Official Municipal Header (updates dynamically with filters) -->
        @php
            $selectedOfficeObj = $selectedOfficeId !== '' ? $offices->firstWhere('office_id', (int) $selectedOfficeId) : null;
            $periodLabel = ($selectedYear === 'all' ? 'All Years' : 'CY ' . $selectedYear)
                . ($selectedMonth !== '' ? ' — ' . \Carbon\Carbon::create()->month((int)$selectedMonth)->format('F') : ' (Full Year)');
            $scopeLabel = $selectedOfficeObj ? $selectedOfficeObj->office_name : 'All Municipal Offices';
        @endphp
        <div class="hidden print:block pb-3 mb-3 border-b-2 border-slate-900">
            <div class="text-center">
                <div class="text-[10px] uppercase tracking-widest text-slate-600">Republic of the Philippines • Province of Camarines Norte</div>
                <div class="text-sm font-bold text-slate-900 uppercase">Municipality of Basud — Office of the Municipal Mayor</div>
                <div class="text-xs font-bold text-slate-800 uppercase tracking-wide mt-1">Employee Leave &amp; Attendance Analytics Report</div>
            </div>
            <div class="mt-2.5 pt-2 border-t border-slate-300 grid grid-cols-3 gap-2 text-[10px] text-slate-700">
                <div><span class="font-bold text-slate-900">Period:</span> {{ $periodLabel }}</div>
                <div class="text-center"><span class="font-bold text-slate-900">Office Scope:</span> {{ $scopeLabel }}</div>
                <div class="text-right"><span class="font-bold text-slate-900">Generated:</span> {{ now()->format('M d, Y • h:i A') }}</div>
            </div>
        </div>

        <!-- Print-Only Formal Executive Summary Table -->
        <div class="hidden print:block mb-3 print-avoid-break">
            <div class="text-[11px] font-bold uppercase tracking-wide text-slate-900 mb-1">I. Executive Summary</div>
            <table class="print-table w-full text-center border border-slate-400">
                <thead>
                    <tr>
                        <th>Personnel (Active)</th>
                        <th>Leave Filings</th>
                        <th>Approved Leave Days</th>
                        <th>Tardiness / UT (Days)</th>
                        <th>LWOP Days</th>
                        <th>Awaiting Mayor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="font-mono font-bold">{{ $summary['total_employees'] }}</td>
                        <td class="font-mono font-bold">{{ $summary['total_applications'] }}</td>
                        <td class="font-mono font-bold">{{ number_format($summary['approved_leave_days'], 3) }}</td>
                        <td class="font-mono font-bold">{{ number_format($summary['tardiness_days'], 3) }}</td>
                        <td class="font-mono font-bold">{{ number_format($summary['lwop_days'], 3) }}</td>
                        <td class="font-mono font-bold">{{ $summary['pending_mayor'] }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- 5 Executive Summary KPI Cards (Screen Only) -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4 print:hidden">
            <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-xs flex flex-col justify-between gap-1.5">
                <span class="text-xs font-semibold text-slate-500">Personnel</span>
                <div class="text-2xl font-extrabold text-slate-900 font-mono tabular-nums">{{ $summary['total_employees'] }}</div>
                <div class="text-[11px] text-slate-400">Active in scope</div>
            </div>

            <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-xs flex flex-col justify-between gap-1.5">
                <span class="text-xs font-semibold text-slate-500">Leave Filings</span>
                <div class="text-2xl font-extrabold text-slate-900 font-mono tabular-nums">{{ $summary['total_applications'] }}</div>
                <div class="text-[11px] text-slate-400">Submitted requests</div>
            </div>

            <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-xs flex flex-col justify-between gap-1.5">
                <span class="text-xs font-semibold text-slate-500">Approved Days</span>
                <div class="text-2xl font-extrabold text-gov-700 font-mono tabular-nums">{{ number_format($summary['approved_leave_days'], 3) }}</div>
                <div class="text-[11px] text-slate-400">Total leave availed</div>
            </div>

            <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-xs flex flex-col justify-between gap-1.5">
                <span class="text-xs font-semibold text-slate-500">Tardiness / UT</span>
                <div class="text-2xl font-extrabold text-amber-700 font-mono tabular-nums">{{ number_format($summary['tardiness_days'], 3) }}</div>
                <div class="text-[11px] text-slate-400">Days deducted</div>
            </div>

            <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-xs flex flex-col justify-between gap-1.5 col-span-2 md:col-span-1">
                <span class="text-xs font-semibold text-slate-500">LWOP / Pending</span>
                <div class="text-2xl font-extrabold text-rose-700 font-mono tabular-nums">{{ number_format($summary['lwop_days'], 3) }}</div>
                <div class="text-[11px] text-slate-500">{{ $summary['pending_mayor'] }} awaiting Mayor</div>
            </div>
        </div>

        <!-- Summary by Municipal Office -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden print-report-section">
            <div class="px-4 py-3.5 border-b border-slate-200 flex items-center justify-between print:py-1.5 print:px-2.5 print:bg-slate-100">
                <h2 class="text-sm font-bold text-slate-900 print:text-[11px] print:uppercase print:tracking-wide">
                    <span class="hidden print:inline">II. </span>Summary by Municipal Office
                </h2>
                <span class="text-xs text-slate-500 font-mono print:text-[10px]">{{ $officeBreakdown->count() }} offices</span>
            </div>
            <div class="overflow-x-auto print-table-wrap">
                <table class="w-full text-left text-xs text-slate-800 print-table">
                    <colgroup class="print-colgroup">
                        <col style="width: 45%;">
                        <col style="width: 9%;">
                        <col style="width: 10%;">
                        <col style="width: 18%;">
                        <col style="width: 18%;">
                    </colgroup>
                    <thead class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-600 border-b border-slate-200">
                        <tr>
                            <th class="py-2.5 px-3 sm:px-4">Office</th>
                            <th class="py-2.5 px-3 text-right hidden sm:table-cell print:table-cell">Staff</th>
                            <th class="py-2.5 px-3 text-right">Filings</th>
                            <th class="py-2.5 px-3 text-right">Leave Days</th>
                            <th class="py-2.5 px-3 sm:px-4 text-right">Tardiness</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($officeBreakdown as $offRow)
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-2.5 px-3 sm:px-4 font-semibold text-slate-900">{{ $offRow['office_name'] }}</td>
                                <td class="py-2.5 px-3 text-right font-mono hidden sm:table-cell print:table-cell">{{ $offRow['headcount'] }}</td>
                                <td class="py-2.5 px-3 text-right font-mono">{{ $offRow['filings'] }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-gov-700 print:text-slate-900">{{ number_format($offRow['approved_days'], 3) }}</td>
                                <td class="py-2.5 px-3 sm:px-4 text-right font-mono font-semibold text-amber-700 print:text-slate-900">{{ number_format($offRow['tardiness_days'], 3) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-slate-500">No office data available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    <!-- Employee Summary Report Table (No Confidential Leave Balances) -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden print-report-section">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex items-center justify-between gap-3 print:py-1.5 print:px-2.5 print:bg-slate-100">
            <h2 class="text-base font-bold text-slate-900 print:text-[11px] print:uppercase print:tracking-wide">
                <span class="hidden print:inline">III. </span>Employee Leave &amp; Attendance Summary Report
            </h2>
            <span class="text-xs font-mono text-slate-500 print:text-[10px]">{{ $employeeRows->count() }} personnel</span>
        </div>

        <div class="overflow-x-auto print-table-wrap">
            <table class="w-full text-left text-xs sm:text-sm text-slate-800 print-table">
                <colgroup class="print-colgroup">
                    <col style="width: 31%;">
                    <col style="width: 25%;">
                    <col style="width: 9%;">
                    <col style="width: 11%;">
                    <col style="width: 13%;">
                    <col style="width: 11%;">
                </colgroup>
                <thead class="bg-slate-50 text-[11px] sm:text-xs font-semibold uppercase text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-3 sm:px-4">Employee</th>
                        <th class="py-3 px-4 hidden md:table-cell print:table-cell">Office</th>
                        <th class="py-3 px-3 text-center hidden sm:table-cell print:table-cell">Filings</th>
                        <th class="py-3 px-3 text-right">Leave Days</th>
                        <th class="py-3 px-3 text-right">Tardiness / UT</th>
                        <th class="py-3 px-3 sm:px-4 text-right">LWOP Days</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($employeeRows as $row)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-3 px-3 sm:px-4">
                                <div class="font-bold text-slate-900">{{ $row['full_name'] }}</div>
                                <div class="text-[11px] text-slate-500">
                                    <span class="font-mono">{{ $row['employee_no'] }}</span> • {{ $row['position'] }}
                                </div>
                                <div class="text-[11px] text-slate-400 md:hidden print:hidden mt-0.5">{{ $row['office_name'] }}</div>
                            </td>
                            <td class="py-3 px-4 text-slate-700 hidden md:table-cell print:table-cell">{{ $row['office_name'] }}</td>
                            <td class="py-3 px-3 text-center font-mono hidden sm:table-cell print:table-cell">
                                <span class="font-bold text-slate-900">{{ $row['approved_count'] }}</span>
                                <span class="text-slate-400 print:text-slate-600">/ {{ $row['total_filings'] }}</span>
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-gov-700 print:text-slate-900 whitespace-nowrap">
                                {{ number_format($row['approved_days'], 3) }}
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-semibold text-amber-700 print:text-slate-900 whitespace-nowrap">
                                {{ number_format($row['tardiness_days'], 3) }}
                            </td>
                            <td class="py-3 px-3 sm:px-4 text-right font-mono font-semibold {{ $row['lwop_days'] > 0 ? 'text-rose-700' : 'text-slate-500' }} print:text-slate-900 whitespace-nowrap">
                                {{ number_format($row['lwop_days'], 3) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-500">No employees match the selected filters.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($employeeRows->isNotEmpty())
                    <tfoot class="hidden print:table-row-group bg-slate-50 font-bold text-slate-900 border-t-2 border-slate-400">
                        <tr>
                            <td colspan="2" class="text-right uppercase">Total ({{ $employeeRows->count() }} Personnel)</td>
                            <td class="text-center font-mono">{{ $employeeRows->sum('approved_count') }} / {{ $employeeRows->sum('total_filings') }}</td>
                            <td class="text-right font-mono">{{ number_format($employeeRows->sum('approved_days'), 3) }}</td>
                            <td class="text-right font-mono">{{ number_format($employeeRows->sum('tardiness_days'), 3) }}</td>
                            <td class="text-right font-mono">{{ number_format($employeeRows->sum('lwop_days'), 3) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    <!-- Print-Only Formal Signatory Footer -->
    <div class="hidden print:grid grid-cols-2 gap-12 pt-8 mt-6 print-avoid-break text-xs text-slate-800">
        <div>
            <div class="text-[10px] uppercase tracking-wider text-slate-500 mb-8">Prepared &amp; Verified By:</div>
            <div class="border-t border-slate-800 pt-1 w-64">
                <div class="font-bold text-slate-900 uppercase">Human Resource Management Unit</div>
                <div class="text-[10px] text-slate-600">Municipality of Basud, Camarines Norte</div>
            </div>
        </div>
        <div class="flex flex-col items-end">
            <div class="w-64">
                <div class="text-[10px] uppercase tracking-wider text-slate-500 mb-8">Noted By:</div>
                <div class="border-t border-slate-800 pt-1">
                    <div class="font-bold text-slate-900 uppercase">Municipal Mayor</div>
                    <div class="text-[10px] text-slate-600">Office of the Municipal Mayor</div>
                </div>
            </div>
        </div>
    </div>
    </div>

</div>

<script>
    const mayorIndexUrl = @json(route('mayor.analytics.index'));
    const mayorExportBaseUrl = @json(route('mayor.analytics.export'));
    const mayorDefaultYear = @json((string) now()->year);

    async function loadMayorAnalyticsRegion(targetUrl) {
        const region = document.getElementById('mayorAnalyticsContentRegion');
        const exportBtn = document.getElementById('mayorExportCsvBtn');
        if (!region) {
            window.location.href = targetUrl;
            return;
        }

        region.classList.add('opacity-50', 'pointer-events-none');
        try {
            const res = await fetch(targetUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            if (!res.ok) throw new Error('Network error');
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newRegion = doc.getElementById('mayorAnalyticsContentRegion');
            if (newRegion) {
                region.innerHTML = newRegion.innerHTML;
                const parsedUrl = new URL(targetUrl, window.location.origin);
                if (exportBtn) {
                    exportBtn.href = mayorExportBaseUrl + parsedUrl.search;
                }
                window.history.replaceState({}, '', targetUrl);
            } else {
                window.location.href = targetUrl;
            }
        } catch (err) {
            window.location.href = targetUrl;
        } finally {
            region.classList.remove('opacity-50', 'pointer-events-none');
        }
    }

    function applyMayorAnalyticsFilters() {
        const form = document.getElementById('mayorAnalyticsFilterForm');
        const resetBtn = document.getElementById('mayorFilterResetBtn');
        if (!form) return;

        const yearVal = document.getElementById('year')?.value || mayorDefaultYear;
        const monthVal = document.getElementById('month')?.value || '';
        const officeVal = document.getElementById('office_id')?.value || '';
        const searchVal = (document.getElementById('search')?.value || '').trim();

        const url = new URL(mayorIndexUrl, window.location.origin);
        url.searchParams.set('year', yearVal);
        if (monthVal) url.searchParams.set('month', monthVal);
        if (officeVal) url.searchParams.set('office_id', officeVal);
        if (searchVal) url.searchParams.set('search', searchVal);

        if (resetBtn) {
            const hasFilter = monthVal !== '' || officeVal !== '' || searchVal !== '' || yearVal === 'all';
            resetBtn.classList.toggle('hidden', !hasFilter);
        }

        loadMayorAnalyticsRegion(url.toString());
    }

    function resetMayorAnalyticsFilters() {
        const yearEl = document.getElementById('year');
        const monthEl = document.getElementById('month');
        const officeEl = document.getElementById('office_id');
        const searchEl = document.getElementById('search');
        if (yearEl) yearEl.value = mayorDefaultYear;
        if (monthEl) monthEl.value = '';
        if (officeEl) officeEl.value = '';
        if (searchEl) searchEl.value = '';
        applyMayorAnalyticsFilters();
    }
</script>
@endsection
