@extends('layouts.app')

@section('title', 'Department Leave Filings - HRMU Basud')

@section('content')
<div class="space-y-6">

    <!-- Header & Department Filter Bar -->
    <div class="bg-white rounded-xl p-4 sm:p-6 shadow-xs border border-slate-200 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <div class="w-11 h-11 rounded-xl bg-gov-50 text-gov-700 border border-gov-200 flex items-center justify-center shrink-0">
                    <i class="ph-bold ph-buildings text-2xl"></i>
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">HR Administration</div>
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900 truncate">
                        {{ $selectedOffice ? $selectedOffice->office_name . ' — Leave Filings' : 'Department Leave Filings' }}
                    </h1>
                </div>
            </div>

            <div class="text-xs font-mono font-bold text-slate-700 bg-slate-100 px-3 py-1.5 rounded-lg border border-slate-200 self-start lg:self-auto">
                {{ $uniqueEmployeesCount }} Employee(s) • {{ $totalApplications }} Filing(s)
            </div>
        </div>

        <!-- Filter Controls -->
        <form method="GET" action="{{ route('hr.department-filings.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 pt-4 border-t border-slate-100">
            <div class="lg:col-span-3">
                <label for="office_id" class="block text-xs font-bold text-slate-700 mb-1">Department / Office</label>
                <select id="office_id" name="office_id" onchange="this.form.submit()" {{ $isScopedDeptHead ? 'disabled' : '' }} class="w-full text-xs sm:text-sm font-semibold text-slate-900 border border-slate-300 rounded-lg px-3 py-2 {{ $isScopedDeptHead ? 'bg-slate-100 cursor-not-allowed' : 'bg-slate-50 focus:bg-white' }} focus:ring-2 focus:ring-gov-600 min-h-10">
                    @if(!$isScopedDeptHead)
                        <option value="">All Municipal Departments</option>
                    @endif
                    @foreach($offices as $off)
                        <option value="{{ $off->office_id }}" {{ (string)$selectedOfficeId === (string)$off->office_id ? 'selected' : '' }}>
                            {{ $off->office_name }}
                        </option>
                    @endforeach
                </select>
                @if($isScopedDeptHead && $selectedOfficeId)
                    <input type="hidden" name="office_id" value="{{ $selectedOfficeId }}">
                @endif
            </div>

            <div class="lg:col-span-2">
                <label for="status" class="block text-xs font-bold text-slate-700 mb-1">Application Status</label>
                <select id="status" name="status" onchange="this.form.submit()" class="w-full text-xs sm:text-sm font-semibold text-slate-900 border border-slate-300 rounded-lg px-3 py-2 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-gov-600 min-h-10">
                    <option value="all" {{ $selectedStatus === 'all' ? 'selected' : '' }}>All Statuses</option>
                    <option value="active_pipeline" {{ $selectedStatus === 'active_pipeline' ? 'selected' : '' }}>Pending / In Transit</option>
                    <option value="Approved" {{ $selectedStatus === 'Approved' ? 'selected' : '' }}>Approved</option>
                    <option value="Recalled" {{ $selectedStatus === 'Recalled' ? 'selected' : '' }}>Recalled</option>
                    <option value="Disapproved" {{ $selectedStatus === 'Disapproved' ? 'selected' : '' }}>Disapproved</option>
                    <option value="Cancelled" {{ $selectedStatus === 'Cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="month" class="block text-xs font-bold text-slate-700 mb-1">Month</label>
                <select id="month" name="month" onchange="this.form.submit()" class="w-full text-xs sm:text-sm font-semibold text-slate-900 border border-slate-300 rounded-lg px-3 py-2 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-gov-600 min-h-10">
                    <option value="">All Months</option>
                    @foreach(range(1, 12) as $m)
                        <option value="{{ $m }}" {{ (string)$selectedMonth === (string)$m ? 'selected' : '' }}>
                            {{ Carbon\Carbon::create()->month($m)->format('F') }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <label for="year" class="block text-xs font-bold text-slate-700 mb-1">Year</label>
                <select id="year" name="year" onchange="this.form.submit()" class="w-full text-xs sm:text-sm font-semibold text-slate-900 border border-slate-300 rounded-lg px-3 py-2 bg-slate-50 focus:bg-white focus:ring-2 focus:ring-gov-600 min-h-10">
                    <option value="">All Years</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" {{ (string)$selectedYear === (string)$yr ? 'selected' : '' }}>
                            {{ $yr }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-3 flex items-end gap-2">
                <div class="flex-1 min-w-0">
                    <label for="search" class="block text-xs font-bold text-slate-700 mb-1">Search Employee or Ref #</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Name, ID, or LV-2026-..."
                        class="w-full text-xs sm:text-sm font-medium text-slate-900 border border-slate-300 rounded-lg px-3 py-2 bg-white focus:ring-2 focus:ring-gov-600 min-h-10"
                    >
                </div>
                <button type="submit" class="px-4 py-2 bg-gov-700 hover:bg-gov-800 text-white rounded-lg text-xs font-bold shadow-xs transition cursor-pointer min-h-10 shrink-0">
                    Filter
                </button>
                @if((!$isScopedDeptHead && $selectedOfficeId) || $selectedStatus !== 'all' || $selectedMonth !== '' || $selectedYear !== '' || $search !== '')
                    <a href="{{ route('hr.department-filings.index') }}" class="px-3 py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-semibold transition min-h-10 inline-flex items-center shrink-0">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- 4 Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 border-t-4 border-t-gov-700 shadow-xs">
            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Employees Who Filed</div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-1 font-mono">{{ $uniqueEmployeesCount }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Distinct personnel</div>
        </div>
        <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 border-t-4 border-t-slate-600 shadow-xs">
            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Applications</div>
            <div class="text-2xl sm:text-3xl font-black text-slate-900 mt-1 font-mono">{{ $totalApplications }}</div>
            <div class="text-[11px] text-slate-500 mt-1">All filed requests</div>
        </div>
        <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 border-t-4 border-t-amber-500 shadow-xs">
            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pending / In Transit</div>
            <div class="text-2xl sm:text-3xl font-black text-amber-700 mt-1 font-mono">{{ $inTransitCount }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Awaiting completion</div>
        </div>
        <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 border-t-4 border-t-emerald-600 shadow-xs">
            <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Approved</div>
            <div class="text-2xl sm:text-3xl font-black text-emerald-700 mt-1 font-mono">{{ $approvedCount }}</div>
            <div class="text-[11px] text-slate-500 mt-1">Completed approvals</div>
        </div>
    </div>

    <!-- Filed Leave Applications Table -->
    <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="px-4 sm:px-6 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
            <h2 class="text-sm sm:text-base font-bold text-slate-900">
                Personnel Leave Applications
            </h2>
            <span class="text-xs font-mono text-slate-500">
                Showing {{ $applications->total() }} record/s
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs sm:text-sm text-slate-800">
                <thead class="bg-slate-900 text-slate-200 text-xs font-bold uppercase tracking-wider font-mono">
                    <tr>
                        <th class="py-3 px-3 sm:px-4">Reference</th>
                        <th class="py-3 px-3 sm:px-4">Employee</th>
                        <th class="py-3 px-4 hidden md:table-cell">Leave Type & Dates</th>
                        <th class="py-3 px-4 text-center hidden sm:table-cell">Days</th>
                        <th class="py-3 px-3 sm:px-4">Status</th>
                        <th class="py-3 px-3 sm:px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($applications as $app)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-3 px-3 sm:px-4 font-mono font-bold text-gov-800 whitespace-nowrap text-xs">
                                {{ $app->reference_code }}
                                <span class="block text-[10px] font-sans font-normal text-slate-400">
                                    Filed {{ \Carbon\Carbon::parse($app->date_of_filing)->format('M d, Y') }}
                                </span>
                            </td>
                            <td class="py-3 px-3 sm:px-4 min-w-0">
                                <div class="font-bold text-slate-900 truncate">{{ $app->employee?->full_name ?? 'Unknown' }}</div>
                                <div class="text-[11px] text-slate-500 font-mono truncate">
                                    {{ $app->employee?->employee_no ?? '—' }} • {{ $app->employee?->office?->office_name ?? 'LGU Basud' }}
                                </div>
                                <div class="text-[11px] text-slate-600 md:hidden mt-0.5">
                                    {{ $app->leaveType?->type_name ?? 'Leave' }} ({{ number_format((float)$app->days_requested, 3) }}d)
                                </div>
                            </td>
                            <td class="py-3 px-4 hidden md:table-cell">
                                <div class="font-semibold text-slate-900">{{ $app->leaveType?->type_name ?? 'Leave' }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ \Carbon\Carbon::parse($app->date_from)->format('M d, Y') }} – {{ \Carbon\Carbon::parse($app->date_to)->format('M d, Y') }}
                                </div>
                            </td>
                            <td class="py-3 px-4 text-center font-mono font-bold text-slate-800 hidden sm:table-cell whitespace-nowrap">
                                {{ number_format((float)$app->days_requested, 3) }}
                            </td>
                            <td class="py-3 px-3 sm:px-4 whitespace-nowrap">
                                @php
                                    $statusClasses = match($app->status) {
                                        'Approved' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                        'Recalled' => 'bg-amber-100 text-amber-900 border-amber-300',
                                        'Disapproved', 'Cancelled' => 'bg-rose-100 text-rose-800 border-rose-200',
                                        'In Transit', 'Under Processing' => 'bg-amber-100 text-amber-800 border-amber-200',
                                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                                    };
                                @endphp
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $statusClasses }}">
                                    {{ $app->status }}
                                </span>
                            </td>
                            <td class="py-3 px-3 sm:px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="{{ route('forms.form6.print', $app->application_id) }}"
                                        target="_blank"
                                        class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold transition inline-flex items-center gap-1"
                                        title="View Pre-Filled CS Form 6"
                                    >
                                        <i class="ph ph-printer text-sm"></i>
                                        <span class="hidden sm:inline">Form 6</span>
                                    </a>
                                    @if($isHrOrAdmin)
                                        <a
                                            href="{{ route('hr.leave-records.index', ['employee_id' => $app->employee_id]) }}"
                                            class="px-2.5 py-1.5 rounded-lg border border-gov-200 bg-gov-50 hover:bg-gov-100 text-gov-800 text-xs font-semibold transition inline-flex items-center gap-1"
                                            title="Open Employee Leave Record"
                                        >
                                            <i class="ph ph-notebook text-sm"></i>
                                            <span class="hidden sm:inline">Ledger</span>
                                        </a>
                                        <button
                                            type="button"
                                            onclick="openHrRemarkModal('{{ $app->application_id }}', '{{ $app->reference_code }}', '{{ addslashes($app->employee?->full_name ?? '') }}')"
                                            class="px-2.5 py-1.5 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-semibold transition inline-flex items-center gap-1 cursor-pointer"
                                            title="Add HR remark or note (HR Staff cannot cancel applications)"
                                        >
                                            <i class="ph ph-note-pencil text-sm"></i>
                                            <span class="hidden sm:inline">Remark</span>
                                        </button>
                                    @endif
                                    @php
                                        $canRecallRow = $app->status === 'Approved'
                                            && (!$app->date_to || \Carbon\Carbon::parse($app->date_to)->gte(\Carbon\Carbon::today()))
                                            && !$isHrOrAdmin
                                            && ($isMayor || ($isDeptHead && (int) Auth::user()->employee_id !== (int) $app->employee_id));
                                    @endphp
                                    @if($app->status === 'Approved' && in_array($app->details_type, ['monetization', 'monetization_special'], true))
                                        <button
                                            type="button"
                                            onclick="openHrAttachLetterModal('{{ $app->application_id }}', '{{ $app->reference_code }}', '{{ addslashes($app->employee?->full_name ?? '') }}')"
                                            class="px-2.5 py-1.5 rounded-lg border border-gov-300 bg-gov-50 hover:bg-gov-100 text-gov-800 text-xs font-semibold transition inline-flex items-center gap-1 cursor-pointer"
                                            title="Attach Mayor-approved physical Letter of Request"
                                        >
                                            <i class="ph ph-paperclip text-sm"></i>
                                            <span class="hidden sm:inline">Attach Letter</span>
                                        </button>
                                    @endif
                                    @if($canRecallRow)
                                        <button
                                            type="button"
                                            onclick="openRecallModal('{{ $app->application_id }}', '{{ $app->reference_code }}', '{{ addslashes($app->employee?->full_name ?? '') }}')"
                                            class="px-2.5 py-1.5 rounded-lg border border-rose-300 bg-rose-50 hover:bg-rose-100 text-rose-800 text-xs font-semibold transition inline-flex items-center gap-1 cursor-pointer"
                                            title="Recall approved leave due to typhoon or emergency"
                                        >
                                            <i class="ph ph-arrow-u-up-left text-sm"></i>
                                            <span class="hidden sm:inline">Recall</span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-slate-500 text-xs sm:text-sm">
                                No leave applications found{{ $selectedOffice ? ' for ' . $selectedOffice->office_name : '' }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($applications->hasPages())
            <div class="px-4 sm:px-6 py-3 border-t border-slate-200 bg-slate-50">
                {{ $applications->links() }}
            </div>
        @endif
    </div>

</div>

<!-- Modal: Add HR Remark / Note -->
<div id="hrRemarkModal" role="dialog" aria-modal="true" onclick="if(event.target === this) closeHrRemarkModal()" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
    <div class="bg-white rounded-2xl max-w-md w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden my-auto" onclick="event.stopPropagation()">
        <div class="shrink-0 bg-slate-50 px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-800 flex items-center justify-center shrink-0">
                    <i class="ph-bold ph-note-pencil text-lg"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 truncate">Add HR Remark / Note</h3>
                    <div class="text-xs font-mono text-slate-500 truncate" id="hrRemarkSubtitle">LV-2026-XXXX</div>
                </div>
            </div>
            <button type="button" onclick="closeHrRemarkModal()" class="text-slate-400 hover:text-slate-700 p-2 min-w-[40px] min-h-[40px] flex items-center justify-center shrink-0 rounded-lg hover:bg-slate-200 transition cursor-pointer" aria-label="Close modal">
                <i class="ph ph-x text-lg"></i>
            </button>
        </div>

        <form id="hrRemarkForm" method="POST" action="" class="flex flex-col flex-1 min-h-0 overflow-hidden">
            @csrf
            <div class="overflow-y-auto flex-1 min-h-0 p-5 space-y-3">
                <p class="text-xs text-slate-600">
                    Add an official HRMU note or remark to this application's routing log. *(Only the Department Head or Mayor can cancel leave applications.)*
                </p>
                <div>
                    <label for="hr_remark_input" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Remark / Note <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="hr_remark_input" name="remarks" rows="3" required maxlength="1000" placeholder="Enter HR verification note or remark..." class="w-full border border-slate-300 rounded-xl p-3 text-xs sm:text-sm text-slate-900 focus:ring-2 focus:ring-gov-600 bg-white"></textarea>
                </div>
            </div>
            <div class="bg-slate-50 px-5 py-3.5 border-t border-slate-200 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 sm:gap-3">
                <button type="button" onclick="closeHrRemarkModal()" class="w-full sm:w-auto px-4 py-2 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-semibold transition cursor-pointer min-h-10">
                    Cancel
                </button>
                <button type="submit" class="w-full sm:w-auto px-5 py-2 bg-gov-700 hover:bg-gov-800 text-white rounded-xl text-xs font-bold shadow-xs transition cursor-pointer min-h-10">
                    Save Remark
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Recall Approved Leave (Emergency / Unforeseen Circumstances) -->
<div id="recallLeaveModal" role="dialog" aria-modal="true" onclick="if(event.target === this) closeRecallModal()" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
    <div class="bg-white rounded-2xl max-w-md w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden my-auto" onclick="event.stopPropagation()">
        <div class="shrink-0 bg-rose-50 px-5 py-4 border-b border-rose-200 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                    <i class="ph-bold ph-arrow-u-up-left text-lg"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 truncate">Recall Approved Leave</h3>
                    <div class="text-xs font-mono text-slate-600 truncate" id="recallSubtitle">LV-2026-XXXX</div>
                </div>
            </div>
            <button type="button" onclick="closeRecallModal()" class="text-slate-400 hover:text-slate-700 p-2 min-w-[40px] min-h-[40px] flex items-center justify-center shrink-0 rounded-lg hover:bg-rose-100 transition cursor-pointer" aria-label="Close modal">
                <i class="ph ph-x text-lg"></i>
            </button>
        </div>

        <form id="recallLeaveForm" method="POST" action="" class="flex flex-col flex-1 min-h-0 overflow-hidden">
            @csrf
            <div class="overflow-y-auto flex-1 min-h-0 p-5 space-y-3">
                <p class="text-xs text-slate-600 leading-relaxed">
                    Recall this already-approved leave due to unforeseen circumstances (e.g., typhoon, calamity, or urgent exigency of service). The status will change to <strong>Recalled</strong> and deducted leave credits will be restored.
                </p>
                <div>
                    <label for="recall_reason_input" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Recall Remarks / Reason <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="recall_reason_input" name="recall_reason" rows="3" required minlength="5" maxlength="500" placeholder="e.g. Recalled due to Typhoon / Emergency exigency of service..." class="w-full border border-slate-300 rounded-xl p-3 text-xs sm:text-sm text-slate-900 focus:ring-2 focus:ring-rose-600 bg-white"></textarea>
                </div>
            </div>
            <div class="bg-slate-50 px-5 py-3.5 border-t border-slate-200 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 sm:gap-3">
                <button type="button" onclick="closeRecallModal()" class="w-full sm:w-auto px-4 py-2 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-semibold transition cursor-pointer min-h-10">
                    Cancel
                </button>
                <button type="submit" class="w-full sm:w-auto px-5 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded-xl text-xs font-bold shadow-xs transition cursor-pointer min-h-10">
                    Confirm Recall
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Attach Mayor-Approved Letter of Request (Monetization) -->
<div id="hrAttachLetterModal" role="dialog" aria-modal="true" onclick="if(event.target === this) closeHrAttachLetterModal()" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-3 sm:p-4">
    <div class="bg-white rounded-2xl max-w-md w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden my-auto" onclick="event.stopPropagation()">
        <div class="shrink-0 bg-slate-50 px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2.5 min-w-0 flex-1">
                <div class="w-9 h-9 rounded-xl bg-gov-100 text-gov-700 flex items-center justify-center shrink-0">
                    <i class="ph-bold ph-paperclip text-lg"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 truncate">Attach Approved Letter of Request</h3>
                    <div class="text-xs font-mono text-slate-500 truncate" id="hrAttachLetterSubtitle">LV-2026-XXXX</div>
                </div>
            </div>
            <button type="button" onclick="closeHrAttachLetterModal()" class="text-slate-400 hover:text-slate-700 p-2 min-w-[40px] min-h-[40px] flex items-center justify-center shrink-0 rounded-lg hover:bg-slate-200 transition cursor-pointer" aria-label="Close modal">
                <i class="ph ph-x text-lg"></i>
            </button>
        </div>

        <form id="hrAttachLetterForm" method="POST" action="" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0 overflow-hidden">
            @csrf
            <div class="overflow-y-auto flex-1 min-h-0 p-5 space-y-3">
                <p class="text-xs text-slate-600 leading-relaxed">
                    Attach the physically approved <strong>Letter of Request addressed to the Mayor</strong> (PDF, JPG, or PNG) to this approved monetization application.
                </p>
                <div>
                    <label for="hr_approved_letter_input" class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                        Approved Letter (PDF, JPG, PNG) <span class="text-rose-500">*</span>
                    </label>
                    <input type="file" id="hr_approved_letter_input" name="approved_letter" accept=".pdf,.jpg,.jpeg,.png" required class="w-full text-xs text-slate-800 border border-slate-300 rounded-xl p-2 bg-white">
                </div>
            </div>
            <div class="bg-slate-50 px-5 py-3.5 border-t border-slate-200 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 sm:gap-3">
                <button type="button" onclick="closeHrAttachLetterModal()" class="w-full sm:w-auto px-4 py-2 bg-white border border-slate-300 hover:bg-slate-100 text-slate-700 rounded-xl text-xs font-semibold transition cursor-pointer min-h-10">
                    Cancel
                </button>
                <button type="submit" class="w-full sm:w-auto px-5 py-2 bg-gov-700 hover:bg-gov-800 text-white rounded-xl text-xs font-bold shadow-xs transition cursor-pointer min-h-10">
                    Attach Letter
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openHrAttachLetterModal(appId, refCode, empName) {
        const form = document.getElementById('hrAttachLetterForm');
        form.action = `/leave/${appId}/attach-approved-letter`;
        document.getElementById('hrAttachLetterSubtitle').textContent = `${refCode}${empName ? ' • ' + empName : ''}`;
        document.getElementById('hr_approved_letter_input').value = '';
        document.getElementById('hrAttachLetterModal').classList.remove('hidden');
    }

    function closeHrAttachLetterModal() {
        document.getElementById('hrAttachLetterModal').classList.add('hidden');
    }
    function openHrRemarkModal(appId, refCode, empName) {
        const form = document.getElementById('hrRemarkForm');
        form.action = `/hr/department-filings/${appId}/remark`;
        document.getElementById('hrRemarkSubtitle').textContent = `${refCode}${empName ? ' • ' + empName : ''}`;
        document.getElementById('hr_remark_input').value = '';
        document.getElementById('hrRemarkModal').classList.remove('hidden');
        document.getElementById('hr_remark_input').focus();
    }

    function closeHrRemarkModal() {
        document.getElementById('hrRemarkModal').classList.add('hidden');
    }

    function openRecallModal(appId, refCode, empName) {
        const form = document.getElementById('recallLeaveForm');
        form.action = `/leave/${appId}/recall`;
        document.getElementById('recallSubtitle').textContent = `${refCode}${empName ? ' • ' + empName : ''}`;
        document.getElementById('recall_reason_input').value = '';
        document.getElementById('recallLeaveModal').classList.remove('hidden');
        document.getElementById('recall_reason_input').focus();
    }

    function closeRecallModal() {
        document.getElementById('recallLeaveModal').classList.add('hidden');
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeHrRemarkModal();
            closeRecallModal();
        }
    });
</script>
@endsection
