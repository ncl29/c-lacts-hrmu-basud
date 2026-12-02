<?php

namespace App\Services;

use App\Models\LeaveApplication;
use App\Models\Office;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * LeaveNotificationService
 *
 * Dispatches real-time email notifications to municipal personnel
 * whenever their leave application status or physical routing updates.
 */
class LeaveNotificationService
{
    /**
     * Send an email via HTTPS Apps Script webhook when configured (Render Free compatibility),
     * otherwise via Laravel's configured SMTP mailer.
     */
    public static function deliverEmail(
        string $recipientEmail,
        string $recipientName,
        string $subject,
        string $messageBody
    ): bool {
        $webhookUrl = trim((string) config('app.mail_webhook.url', ''));

        if ($webhookUrl !== '') {
            $response = Http::timeout(15)->post($webhookUrl, [
                'secret' => (string) config('app.mail_webhook.secret', 'clacts_hrmu_basud_2026'),
                'to' => $recipientEmail,
                'name' => $recipientName,
                'subject' => $subject,
                'body' => $messageBody,
            ]);

            if ($response->failed()) {
                throw new \RuntimeException("Email webhook HTTP {$response->status()}: " . substr($response->body(), 0, 200));
            }

            $json = $response->json();
            if (is_array($json) && array_key_exists('ok', $json) && !$json['ok']) {
                throw new \RuntimeException("Email webhook rejected request: " . ($json['error'] ?? 'Unknown error'));
            }

            return true;
        }

        config(['mail.mailers.smtp.timeout' => 10]);
        Mail::raw($messageBody, function ($message) use ($recipientEmail, $recipientName, $subject) {
            $message->to($recipientEmail, $recipientName)
                ->subject($subject);
        });

        return true;
    }
    /**
     * Dispatch an email notification to the applicant whenever their leave status updates.
     *
     * @param LeaveApplication $application
     * @param string $actionName Action recorded (e.g. RECEIVED, RECOMMENDED, APPROVED_PHYSICAL, DISAPPROVED_PHYSICAL, DISPATCHED, FILED, CANCELLED)
     * @param Office|null $station Office station where action occurred
     * @param string|null $remarks Any clerk/head remarks or notes
     * @return bool
     */
    public static function notifyStatusUpdate(
        LeaveApplication $application,
        string $actionName,
        ?Office $station = null,
        ?string $remarks = null
    ): bool {
        // Ensure relations are loaded (even if employee was preloaded without user)
        $application->loadMissing(['employee.user', 'leaveType']);

        $employee = $application->employee;
        if (!$employee) {
            return false;
        }

        // Determine recipient email from linked user account (with lookup fallback)
        $recipientEmail = $employee->user?->email;
        if (empty($recipientEmail)) {
            $recipientEmail = \App\Models\User::where('employee_id', $employee->employee_id)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->value('email');
        }
        if (empty($recipientEmail)) {
            Log::info("Status update email skipped: No registered email found for employee #{$employee->employee_id} ({$employee->full_name}).");
            return false;
        }

        $recipientName = $employee->full_name;
        $referenceCode = $application->reference_code;
        $leaveType = $application->leaveType?->type_name ?? 'Leave';
        $rawDays = (float) $application->days_requested;
        $daysRequested = fmod($rawDays, 1.0) == 0.0
            ? (string) (int) $rawDays
            : rtrim(rtrim(number_format($rawDays, 3), '0'), '.');
        $stationName = $station?->office_name ?? 'Municipal Office';
        $currentStatus = $application->status;
        $formattedDate = Carbon::now()->format('F d, Y \a\t h:i A');

        if ($application->date_from && $application->date_to) {
            $from = Carbon::parse($application->date_from);
            $to = Carbon::parse($application->date_to);
            $inclusiveDates = $from->isSameDay($to)
                ? $from->format('F d, Y')
                : $from->format('F d, Y') . ' – ' . $to->format('F d, Y');
        } else {
            $inclusiveDates = 'N/A';
        }

        // Formal, plain-English action title & explanatory summary
        [$friendlyAction, $actionSummary] = match ($actionName) {
            'FILED' => [
                'Application Filed',
                "Your leave application ({$referenceCode}) has been recorded in C-LACTS. Please print your Civil Service Form No. 6, sign it, and submit the physical copy to your Department Office for endorsement.",
            ],
            'RECEIVED' => [
                "Received at {$stationName}",
                "Your leave application ({$referenceCode}) has been physically received at {$stationName} and is now undergoing review.",
            ],
            'RECOMMENDED' => [
                'Recommended for Approval',
                "Your leave application ({$referenceCode}) has been recommended for approval by the Department Head at {$stationName}.",
            ],
            'RECOMMENDED_DISAPPROVAL' => [
                'Recommended for Disapproval',
                "Your leave application ({$referenceCode}) has been recommended for disapproval at {$stationName}. Please see the remarks below for the stated reason.",
            ],
            'DISPATCHED' => [
                "Forwarded from {$stationName}",
                "Your leave application ({$referenceCode}) has been forwarded from {$stationName} to the next office for further action.",
            ],
            'CERTIFIED_SECTION_7A' => [
                'Leave Credits Certified (Section 7.A)',
                "Your leave credits under Section 7.A of CS Form No. 6 for application {$referenceCode} have been certified by the HRMU.",
            ],
            'ATTACHMENT_VERIFIED' => [
                'Supporting Document Verified',
                "The supporting document(s) submitted for your leave application ({$referenceCode}) have been verified by the HRMU.",
            ],
            'ATTACHMENT_REJECTED' => [
                'Supporting Document Returned / Rejected',
                "A supporting document for your leave application ({$referenceCode}) was not accepted by the HRMU. Please review the remarks below and coordinate with HRMU.",
            ],
            'ATTACHMENT_PENDING' => [
                'Supporting Document Under Review',
                "The verification status of a supporting document for your leave application ({$referenceCode}) has been set back to pending review.",
            ],
            'APPROVED_PHYSICAL' => [
                'Approved by the Municipal Mayor',
                "We are pleased to inform you that your leave application ({$referenceCode}) has been officially APPROVED by the Municipal Mayor. Your leave balance has been updated accordingly.",
            ],
            'DISAPPROVED_PHYSICAL' => [
                'Disapproved by the Municipal Mayor',
                "Please be informed that your leave application ({$referenceCode}) has been DISAPPROVED by the Municipal Mayor. Kindly review the remarks below for details.",
            ],
            'CANCELLED' => [
                'Application Cancelled',
                "Your leave application ({$referenceCode}) has been cancelled within the 7-working-day cancellation period. Any deducted leave credits have been restored to your record.",
            ],
            'RECALLED' => [
                'Approved Leave Recalled',
                "Please be advised that your previously approved leave application ({$referenceCode}) has been RECALLED due to unforeseen circumstances or exigency of service. Any deducted leave credits have been restored to your record.",
            ],
            default => [
                ucwords(strtolower(str_replace('_', ' ', $actionName))),
                "There is a new status update on your leave application ({$referenceCode}).",
            ],
        };

        $subject = "[C-LACTS | {$referenceCode}] {$friendlyAction}";

        $messageBody = "REPUBLIC OF THE PHILIPPINES\n" .
            "MUNICIPALITY OF BASUD, CAMARINES NORTE\n" .
            "Human Resource Management Unit (HRMU)\n" .
            "============================================================\n\n" .
            "Dear {$recipientName},\n\n" .
            "{$actionSummary}\n\n" .
            "APPLICATION SUMMARY\n" .
            "  Reference No.    : {$referenceCode}\n" .
            "  Leave Type       : {$leaveType}\n" .
            "  Duration         : {$daysRequested} working day(s)\n" .
            "  Inclusive Dates  : {$inclusiveDates}\n\n" .
            "STATUS UPDATE\n" .
            "  Action Taken     : {$friendlyAction}\n" .
            "  Office           : {$stationName}\n" .
            "  Current Status   : {$currentStatus}\n" .
            "  Date & Time      : {$formattedDate}\n";

        if (!empty($remarks)) {
            $messageBody .= "  Remarks / Reason : {$remarks}\n";
        }

        $messageBody .= "\n============================================================\n" .
            "You may log in to the C-LACTS portal at any time to view your routing timeline, print CS Form No. 6, or check your leave balances.\n\n" .
            "Respectfully,\n" .
            "Human Resource Management Unit (HRMU)\n" .
            "Local Government Unit of Basud, Camarines Norte\n\n" .
            "(This is an automated system notification. Please do not reply to this email.)\n";

        try {
            self::deliverEmail($recipientEmail, $recipientName, $subject, $messageBody);
            Log::info("Status update notification sent to {$recipientEmail} for [{$referenceCode}] - Action: {$actionName}");
            return true;
        } catch (\Throwable $e) {
            Log::warning("Status update notification failed for [{$referenceCode}]: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Dispatch an upcoming leave schedule reminder with cancellation window notice.
     * Strict Guardrails:
     * - If the application is already Cancelled or Disapproved, refrains from sending email.
     * - Evaluates whether the statutory 7-working-day cancellation window is still active.
     * - Milestone Deduplication: Prevents email fatigue by caching dispatched milestone keys.
     *
     * @param LeaveApplication $application
     * @param int $daysUntilStart Days until leave commences
     * @param string $milestone Milestone key: '7_days_prior', '3_days_prior', '1_day_prior', 'starts_today', 'cancellation_closing', or 'general'
     * @param bool $force Bypass milestone deduplication cache (useful for testing or manual triggers)
     * @return bool
     */
    public static function notifyUpcomingLeaveReminder(
        LeaveApplication $application, 
        int $daysUntilStart, 
        string $milestone = 'general', 
        bool $force = false
    ): bool {
        // 1. Strict Negative Guardrail: Refrain if application is already cancelled or disapproved
        if (in_array($application->status, ['Cancelled', 'Disapproved', 'Recalled'])) {
            Log::info("Upcoming leave reminder skipped: Application #{$application->reference_code} is already {$application->status}.");
            return false;
        }

        // 2. Deduplication check: prevent sending the same milestone email multiple times
        $cacheKey = "leave_reminder_milestone_{$application->application_id}_{$milestone}";
        if (!$force && $milestone !== 'general') {
            if (Cache::has($cacheKey)) {
                Log::info("Upcoming leave reminder [{$milestone}] skipped for [{$application->reference_code}]: already dispatched previously.");
                return false;
            }
        }

        if (!$application->relationLoaded('employee')) {
            $application->load(['employee.user', 'leaveType']);
        }

        $employee = $application->employee;
        if (!$employee) {
            return false;
        }

        $recipientEmail = $employee->user?->email;
        if (empty($recipientEmail)) {
            Log::info("Upcoming leave reminder skipped: No email found for employee #{$employee->employee_id}.");
            return false;
        }

        $recipientName = $employee->full_name;
        $referenceCode = $application->reference_code;
        $leaveType = $application->leaveType?->type_name ?? 'Leave';
        $daysRequested = number_format($application->days_requested, 3);
        $dateFrom = Carbon::parse($application->date_from);
        $dateTo = Carbon::parse($application->date_to);
        $inclusiveDates = $dateFrom->format('F d, Y') . ($dateFrom->ne($dateTo) ? ' to ' . $dateTo->format('F d, Y') : '');

        // 3. Cancellation window evaluation (7 working days from filing)
        $now = Carbon::now();
        $filedAt = Carbon::parse($application->created_at ?? $application->date_of_filing);
        $cancelDeadline = \App\Services\WorkingDayService::getCancellationDeadline($filedAt, 7);
        $canCancel = $now->lte($cancelDeadline);
        $formattedCancelDeadline = $cancelDeadline->format('F d, Y • h:i A');
        $workdaysLeft = $canCancel ? \App\Services\WorkingDayService::getRemainingWorkingDays($cancelDeadline, $now) : 0;

        // Formulate milestone-specific Subject and Intro
        if ($milestone === 'cancellation_closing') {
            $subject = "C-LACTS Urgent Notice: 1 Working Day Left to Cancel Leave Application [{$referenceCode}]";
            $headlineAlert = "URGENT CANCELLATION NOTICE:\n" .
                "• Under municipal leave guidelines, your statutory 7-working-day cancellation window expires on {$formattedCancelDeadline}.\n" .
                "• If your schedule has changed and you no longer wish to proceed with this leave, please cancel it today via the C-LACTS portal.\n" .
                "• Cancelling will automatically restore any deducted credits back to your official leave ledger.\n\n";
        } elseif ($milestone === '1_day_prior') {
            $subject = "C-LACTS Final Reminder: Your Leave Begins Tomorrow [{$referenceCode}]";
            $headlineAlert = "LEAVE COMMENCEMENT REMINDER:\n" .
                "• Your scheduled leave commences TOMORROW (" . $dateFrom->format('F d, Y') . ").\n" .
                "• Please coordinate turnover of responsibilities with your office supervisor if applicable.\n\n";
        } elseif ($milestone === '3_days_prior') {
            $subject = "C-LACTS Reminder: Your Leave Begins in 3 Days [{$referenceCode}]";
            $headlineAlert = "UPCOMING SCHEDULE NOTICE:\n" .
                "• Your leave is scheduled to begin in 3 days on " . $dateFrom->format('F d, Y') . ".\n\n";
        } elseif ($milestone === '7_days_prior') {
            $subject = "C-LACTS Notice: Upcoming Leave in 7 Days [{$referenceCode}] - Cancellation Window Active";
            $headlineAlert = "ADVANCE SCHEDULE NOTICE:\n" .
                "• Your leave is scheduled to begin in 7 days on " . $dateFrom->format('F d, Y') . ".\n\n";
        } elseif ($milestone === 'starts_today') {
            $subject = "C-LACTS Notice: Your Scheduled Leave Begins Today [{$referenceCode}]";
            $headlineAlert = "LEAVE COMMENCEMENT TODAY:\n" .
                "• Your scheduled leave begins TODAY (" . $dateFrom->format('F d, Y') . ").\n\n";
        } else {
            $subject = "C-LACTS Notice: Upcoming Leave Schedule [{$referenceCode}] - Starts in {$daysUntilStart} Day(s)";
            $headlineAlert = "";
        }

        // Formulate timing text
        if ($daysUntilStart === 0) {
            $whenText = "begins TODAY (" . $dateFrom->format('F d, Y') . ")";
        } elseif ($daysUntilStart === 1) {
            $whenText = "begins TOMORROW (" . $dateFrom->format('F d, Y') . ")";
        } else {
            $whenText = "begins in {$daysUntilStart} days on " . $dateFrom->format('F d, Y');
        }

        $messageBody = "REPUBLIC OF THE PHILIPPINES\n" .
            "MUNICIPALITY OF BASUD, CAMARINES NORTE\n" .
            "Human Resource Management Unit (HRMU)\n" .
            "============================================================\n\n" .
            "Dear {$recipientName},\n\n" .
            "This is an official reminder regarding your upcoming Civil Service leave application.\n\n";

        if (!empty($headlineAlert)) {
            $messageBody .= $headlineAlert;
        }

        $messageBody .= "APPLICATION & SCHEDULE DETAILS\n" .
            "  Reference No.    : {$referenceCode}\n" .
            "  Leave Type       : {$leaveType}\n" .
            "  Duration         : {$daysRequested} working day(s)\n" .
            "  Inclusive Dates  : {$inclusiveDates}\n" .
            "  Schedule         : Your leave {$whenText}.\n" .
            "  Current Status   : {$application->status}\n\n";

        if ($canCancel) {
            $messageBody .= "CANCELLATION WINDOW (7 WORKING DAYS)\n" .
                "  You may still cancel this application before {$formattedCancelDeadline} ({$workdaysLeft} working day(s) remaining).\n" .
                "  To cancel, log in to your C-LACTS Employee Self-Service dashboard and select 'Cancel'. Any deducted credits will be restored automatically.\n\n";
        } else {
            $messageBody .= "CANCELLATION POLICY NOTICE\n" .
                "  The 7-working-day cancellation window for this application expired on {$formattedCancelDeadline}.\n" .
                "  For changes after this deadline, please coordinate with your Department Head or the HRMU.\n\n";
        }

        $messageBody .= "--------------------------------------------------------------------\n" .
            "Human Resource Management Unit (HRMU)\n" .
            "Municipality of Basud, Camarines Norte\n";

        try {
            self::deliverEmail($recipientEmail, $recipientName, $subject, $messageBody);
            Log::info("Upcoming leave reminder [{$milestone}] email sent to {$recipientEmail} for [{$referenceCode}].");

            // Store milestone in cache for 45 days to eliminate duplicates
            if ($milestone !== 'general') {
                Cache::put($cacheKey, now()->toIso8601String(), now()->addDays(45));
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning("Upcoming leave reminder email failed for [{$referenceCode}]: " . $e->getMessage());
            return false;
        }
    }
}
