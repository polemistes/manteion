<?php

namespace App\Enums;

/**
 * What an administrator can ask to be emailed about, while the site is
 * being tested. Cases are in display order.
 */
enum AdminAlert: string
{
    case NewUser = 'new_user';
    case AccountDeleted = 'account_deleted';
    case AccountSuspended = 'account_suspended';
    case MessageSent = 'message_sent';
    case EventCreated = 'event_created';
    case LeafletPublished = 'leaflet_published';
    case ReportFiled = 'report_filed';
    case ProblemReported = 'problem_reported';

    /**
     * Whether an administrator gets this email before choosing. Only what
     * testers write to staff is on: it is why "Report a problem" exists.
     */
    public function enabledByDefault(): bool
    {
        return $this === self::ProblemReported;
    }
}
