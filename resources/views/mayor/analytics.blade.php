@extends('layouts.app')

@section('title', 'Employee Analytics & Summary Report - C-LACTS HRMU Basud')

@section('content')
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
                    <p class="text-xs text-slate-500">Workforce leave activity &amp; attendance summary (balances excluded for privacy)</p>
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
        <div class="hidden print:block border-b-2 border-slate-900 pb-4 mb-4">
            <div class="text-center">
                <div class="text-xs uppercase tracking-widest text-slate-600">Republic of the Philippines • Province of Camarines Norte</div>
                <div class="text-base font-bold text-slate-900">Municipality of Basud — Office of the Municipal Mayor</div>
                <div class="text-sm font-bold text-slate-800 mt-1">Employee Leave &amp; Attendance Analytics Report</div>
                <div class="text-xs text-slate-600 mt-0.5">
                    Period: {{ $selectedYear === 'all' ? 'All Years' : 'CY ' . $selectedYear }}{{ $selectedMonth !== '' ? ' • ' . \Carbon\Carbon::create()->month((int)$selectedMonth)->format('F') : '' }}
                    • Generated {{ now()->format('M d, Y h:i A') }}
                </div>
            </div>
        </div>

        <!-- 5 Executive Summary KPI Cards -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 sm:gap-4">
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
        <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="px-4 py-3.5 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-900">Summary by Municipal Office</h2>
                <span class="text-xs text-slate-500 font-mono">{{ $officeBreakdown->count() }} offices</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-800">
                    <thead class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-600 border-b border-slate-200">
                        <tr>
                            <th class="py-2.5 px-3 sm:px-4">Office</th>
                            <th class="py-2.5 px-3 text-right hidden sm:table-cell">Staff</th>
                            <th class="py-2.5 px-3 text-right">Filings</th>
                            <th class="py-2.5 px-3 text-right">Leave Days</th>
                            <th class="py-2.5 px-3 sm:px-4 text-right">Tardiness</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($officeBreakdown as $offRow)
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-2.5 px-3 sm:px-4 font-semibold text-slate-900">{{ $offRow['office_name'] }}</td>
                                <td class="py-2.5 px-3 text-right font-mono hidden sm:table-cell">{{ $offRow['headcount'] }}</td>
                                <td class="py-2.5 px-3 text-right font-mono">{{ $offRow['filings'] }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-gov-700">{{ number_format($offRow['approved_days'], 3) }}</td>
                                <td class="py-2.5 px-3 sm:px-4 text-right font-mono font-semibold text-amber-700">{{ number_format($offRow['tardiness_days'], 3) }}</td>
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
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-slate-200 flex items-center justify-between gap-3">
            <h2 class="text-base font-bold text-slate-900">Employee Leave &amp; Attendance Summary Report</h2>
            <span class="text-xs font-mono text-slate-500">{{ $employeeRows->count() }} personnel</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs sm:text-sm text-slate-800">
                <thead class="bg-slate-50 text-[11px] sm:text-xs font-semibold uppercase text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-3 sm:px-4">Employee</th>
                        <th class="py-3 px-4 hidden md:table-cell">Office</th>
                        <th class="py-3 px-3 text-center hidden sm:table-cell">Filings</th>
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
                                <div class="text-[11px] text-slate-400 md:hidden mt-0.5">{{ $row['office_name'] }}</div>
                            </td>
                            <td class="py-3 px-4 text-slate-700 hidden md:table-cell">{{ $row['office_name'] }}</td>
                            <td class="py-3 px-3 text-center font-mono hidden sm:table-cell">
                                <span class="font-bold text-slate-900">{{ $row['approved_count'] }}</span>
                                <span class="text-slate-400">/ {{ $row['total_filings'] }}</span>
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-gov-700 whitespace-nowrap">
                                {{ number_format($row['approved_days'], 3) }}
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-semibold text-amber-700 whitespace-nowrap">
                                {{ number_format($row['tardiness_days'], 3) }}
                            </td>
                            <td class="py-3 px-3 sm:px-4 text-right font-mono font-semibold {{ $row['lwop_days'] > 0 ? 'text-rose-700' : 'text-slate-500' }} whitespace-nowrap">
                                {{ number_format($row['lwop_days'], 3) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-500">No employees match the selected filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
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
