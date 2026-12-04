<?php

namespace App\Services;

use App\Http\Controllers\DocumentRoutingController;
use App\Models\LeaveApplication;
use App\Models\Office;
use App\Models\User;
use App\Notifications\LeaveRoutingNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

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

        // Dispatch in-app notification to applicant + station reviewers (for RECEIVED)
        self::dispatchInAppAndStationNotifications($application, $actionName, $station);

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

        // Concise, formal action title & 1-sentence summary
        [$friendlyAction, $actionSummary] = match ($actionName) {
            'FILED' => [
                'Application Filed',
                "Your leave application ({$referenceCode}) has been filed. Please print, sign, and submit CS Form No. 6 to your Department Office.",
            ],
            'RECEIVED' => [
                "Received at {$stationName}",
                "Your leave application ({$referenceCode}) was received at {$stationName}.",
            ],
            'RECOMMENDED' => [
                'Recommended for Approval',
                "Your leave application ({$referenceCode}) was recommended for approval at {$stationName}.",
            ],
            'RECOMMENDED_DISAPPROVAL' => [
                'Recommended for Disapproval',
                "Your leave application ({$referenceCode}) was recommended for disapproval at {$stationName}. See remarks below.",
            ],
            'DISPATCHED' => [
                "Forwarded from {$stationName}",
                "Your leave application ({$referenceCode}) was forwarded from {$stationName} to the next office.",
            ],
            'CERTIFIED_SECTION_7A' => [
                'Leave Credits Certified',
                "Your leave credits (Section 7.A) for {$referenceCode} have been certified by HRMU.",
            ],
            'ATTACHMENT_VERIFIED' => [
                'Attachment Verified',
                "Your supporting document for {$referenceCode} has been verified by HRMU.",
            ],
            'ATTACHMENT_REJECTED' => [
                'Attachment Rejected',
                "Your supporting document for {$referenceCode} was not accepted. Please check remarks and coordinate with HRMU.",
            ],
            'ATTACHMENT_PENDING' => [
                'Attachment Under Review',
                "Your supporting document for {$referenceCode} is under review by HRMU.",
            ],
            'APPROVED_PHYSICAL' => [
                'Approved by the Mayor',
                "Your leave application ({$referenceCode}) has been APPROVED by the Municipal Mayor.",
            ],
            'DISAPPROVED_PHYSICAL' => [
                'Disapproved by the Mayor',
                "Your leave application ({$referenceCode}) has been DISAPPROVED by the Municipal Mayor. See remarks below.",
            ],
            'CANCELLED' => [
                'Application Cancelled',
                "Your leave application ({$referenceCode}) has been cancelled and any deducted credits were restored.",
            ],
            'RECALLED' => [
                'Approved Leave Recalled',
                "Your approved leave ({$referenceCode}) was recalled due to unforeseen circumstances. Deducted credits were restored.",
            ],
            default => [
                ucwords(strtolower(str_replace('_', ' ', $actionName))),
                "Status update for your leave application ({$referenceCode}).",
            ],
        };

        $subject = "[C-LACTS | {$referenceCode}] {$friendlyAction}";

        $messageBody = "HRMU - Municipality of Basud (C-LACTS)\n\n" .
            "Dear {$recipientName},\n\n" .
            "{$actionSummary}\n\n" .
            "Reference No. : {$referenceCode}\n" .
            "Leave Type    : {$leaveType} ({$daysRequested} day(s))\n" .
            "Dates         : {$inclusiveDates}\n" .
            "Status        : {$currentStatus}\n" .
            "Office / Time : {$stationName} ({$formattedDate})\n";

        if (!empty($remarks)) {
            $messageBody .= "Remarks       : {$remarks}\n";
        }

        $messageBody .= "\nLog in to C-LACTS to view your timeline or print CS Form No. 6.\n\n" .
            "Respectfully,\n" .
            "HRMU Basud (Automated Notice — Do Not Reply)\n";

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
     * Dispatch in-app bell notifications to the applicant on status updates,
     * and notify appropriate station reviewers (both in-app and via safe email)
     * whenever a leave application is marked RECEIVED.
     */
    protected static function dispatchInAppAndStationNotifications(
        LeaveApplication $application,
        string $actionName,
        ?Office $station = null
    ): void {
        $referenceCode = $application->reference_code;
        $stationName = $station?->office_name ?? 'Municipal Office';
        $hasNotificationsTable = self::ensureNotificationsTable();

        // 1. In-app notification to applicant
        $applicantUser = $application->employee?->user
            ?? User::where('employee_id', $application->employee_id)->first();

        if ($applicantUser && $hasNotificationsTable) {
            $applicantTitle = match ($actionName) {
                'RECEIVED' => "Received at {$stationName}",
                'RECOMMENDED' => 'Recommended by Department Head',
                'RECOMMENDED_DISAPPROVAL' => 'Not Recommended by Department Head',
                'APPROVED_PHYSICAL' => 'Approved by Municipal Mayor',
                'DISAPPROVED_PHYSICAL' => 'Disapproved by Municipal Mayor',
                'DISPATCHED' => "Dispatched from {$stationName}",
                'CANCELLED' => 'Application Cancelled',
                'RECALLED' => 'Application Recalled',
                default => "Update: {$referenceCode}",
            };
            $applicantMsg = $actionName === 'RECEIVED'
                ? "Application {$referenceCode} was received at {$stationName}."
                : "Application {$referenceCode} status is now {$application->status}.";

            try {
                $applicantUser->notify(new LeaveRoutingNotification(
                    $applicantTitle,
                    $applicantMsg,
                    $referenceCode,
                    $actionName,
                    $stationName,
                    route('employee.dashboard')
                ));
            } catch (\Throwable $e) {
                Log::warning("In-app notification failed for applicant [{$referenceCode}]: " . $e->getMessage());
            }
        }

        // 2. Notify appropriate reviewers/handlers across the whole system based on workflow action
        $notifiableActions = [
            'FILED',
            'RECEIVED',
            'RECOMMENDED',
            'RECOMMENDED_DISAPPROVAL',
            'APPROVED_PHYSICAL',
            'DISAPPROVED_PHYSICAL',
            'CANCELLED',
            'RECALLED',
        ];
        if (!in_array($actionName, $notifiableActions, true)) {
            return;
        }

        $isMayorStation = $station ? DocumentRoutingController::isMayorOffice($station) : false;
        $isHrmuStation = $station ? DocumentRoutingController::isHrmuOffice($station) : false;
        $applicantOfficeId = (int) ($application->employee?->office_id ?? 0);

        $activeUsers = User::with('employee')->where('is_active', true)->get();
        $reviewers = $activeUsers->filter(function (User $u) use ($applicantUser, $station, $isMayorStation, $isHrmuStation, $actionName, $applicantOfficeId) {
            if ($applicantUser && (int) $u->user_id === (int) $applicantUser->user_id) {
                return false;
            }
            $userOfficeId = (int) ($u->employee?->office_id ?? 0);

            if ($actionName === 'FILED') {
                // Notify applicant's office head/clerks + HRMU staff
                return $u->role === 'hrmu_staff'
                    || $u->isDepartmentHead($applicantOfficeId)
                    || ($userOfficeId === $applicantOfficeId && ($u->role === 'routing_clerk' || str_ends_with(strtolower($u->username), '-001')));
            }

            if ($actionName === 'RECEIVED' && $station) {
                if ($isMayorStation) {
                    return $u->isMayor() || $userOfficeId === (int) $station->office_id;
                }
                if ($isHrmuStation) {
                    return $u->role === 'hrmu_staff';
                }
                return $u->isDepartmentHead($station->office_id)
                    || ($userOfficeId === (int) $station->office_id && ($u->role === 'routing_clerk' || str_ends_with(strtolower($u->username), '-001')));
            }

            if (in_array($actionName, ['RECOMMENDED', 'RECOMMENDED_DISAPPROVAL', 'APPROVED_PHYSICAL', 'DISAPPROVED_PHYSICAL'], true)) {
                return $u->role === 'hrmu_staff';
            }

            if (in_array($actionName, ['CANCELLED', 'RECALLED'], true)) {
                return $u->role === 'hrmu_staff' || $u->isDepartmentHead($applicantOfficeId);
            }

            return false;
        });

        $reviewerTitle = match ($actionName) {
            'FILED' => "New Application Filed ({$stationName})",
            'RECEIVED' => "Application Received at {$stationName}",
            'RECOMMENDED' => "Recommended at {$stationName}",
            'RECOMMENDED_DISAPPROVAL' => "Not Recommended at {$stationName}",
            'APPROVED_PHYSICAL' => "Approved by Municipal Mayor",
            'DISAPPROVED_PHYSICAL' => "Disapproved by Municipal Mayor",
            'CANCELLED' => "Application Cancelled",
            'RECALLED' => "Approved Leave Recalled",
            default => "Leave Update: {$referenceCode}",
        };
        $reviewerMsg = match ($actionName) {
            'FILED' => "Leave application {$referenceCode} was filed in {$stationName} and awaits physical receipt.",
            'RECEIVED' => "Leave application {$referenceCode} has arrived at {$stationName} for review.",
            'RECOMMENDED' => "Leave application {$referenceCode} was recommended for approval and is ready for next routing.",
            'RECOMMENDED_DISAPPROVAL' => "Leave application {$referenceCode} was not recommended at {$stationName}.",
            'APPROVED_PHYSICAL' => "Leave application {$referenceCode} was approved by the Municipal Mayor.",
            'DISAPPROVED_PHYSICAL' => "Leave application {$referenceCode} was disapproved by the Municipal Mayor.",
            'CANCELLED' => "Leave application {$referenceCode} was cancelled.",
            'RECALLED' => "Approved leave {$referenceCode} was recalled.",
            default => "Leave application {$referenceCode} status is now {$application->status}.",
        };

        foreach ($reviewers as $reviewer) {
            $reviewerUrl = match ($reviewer->role) {
                'hrmu_staff' => route('hr.department-filings.index'),
                'admin' => route('admin.dashboard'),
                default => route('clerk.scanner'),
            };
            if ($hasNotificationsTable) {
                try {
                    $reviewer->notify(new LeaveRoutingNotification(
                        $reviewerTitle,
                        $reviewerMsg,
                        $referenceCode,
                        $actionName,
                        $stationName,
                        $reviewerUrl
                    ));
                } catch (\Throwable $e) {
                    Log::warning("In-app reviewer notification failed for user #{$reviewer->user_id} [{$referenceCode}]: " . $e->getMessage());
                }
            }

            if (!empty($reviewer->email)) {
                $reviewerName = $reviewer->employee?->full_name ?? $reviewer->username;
                $emailSubject = "[C-LACTS | {$referenceCode}] {$reviewerTitle}";
                $emailIntro = $reviewerMsg;
                $emailBody = "HRMU - Municipality of Basud (C-LACTS)\n\n" .
                    "Dear {$reviewerName},\n\n" .
                    "{$emailIntro}\n\n" .
                    "Reference No. : {$referenceCode}\n" .
                    "Office        : {$stationName}\n" .
                    "Current Status: {$application->status}\n\n" .
                    "Please log in to C-LACTS to review or update the routing status.\n\n" .
                    "Respectfully,\n" .
                    "HRMU Basud (Automated Notice — Do Not Reply)\n";

                try {
                    self::deliverEmail($reviewer->email, $reviewerName, $emailSubject, $emailBody);
                } catch (\Throwable $e) {
                    Log::warning("Reviewer email notification failed for {$reviewer->email} [{$referenceCode}]: " . $e->getMessage());
                }
            }
        }
    }

    /**
     * Ensure the Laravel notifications table exists (auto-creates if migration hasn't run yet).
     */
    public static function ensureNotificationsTable(): bool
    {
        if (Schema::hasTable('notifications')) {
            return true;
        }

        try {
            Schema::create('notifications', function ($table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
            return true;
        } catch (\Throwable $e) {
            Log::warning('Could not auto-create notifications table: ' . $e->getMessage());
            return Schema::hasTable('notifications');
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

        $messageBody = "HRMU - Municipality of Basud (C-LACTS)\n\n" .
            "Dear {$recipientName},\n\n" .
            "Reminder: Your leave ({$referenceCode}) {$whenText}.\n\n" .
            "Leave Type : {$leaveType} ({$daysRequested} day(s))\n" .
            "Dates      : {$inclusiveDates}\n" .
            "Status     : {$application->status}\n";

        if ($canCancel) {
            $messageBody .= "Cancel By  : {$formattedCancelDeadline} ({$workdaysLeft} working day(s) left)\n\n";
        } else {
            $messageBody .= "Note       : 7-working-day cancellation window ended on {$formattedCancelDeadline}.\n\n";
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
