<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\Enquiry;
use App\Models\User;
use App\Notifications\EnquiryReceived;
use App\Notifications\EnquiryReceivedPush;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells the studio a lead came in: the email alert and the push to everyone
 * who can see enquiries. Shared by the contact form and the free reel audit.
 * Call it after the enquiry is saved -- the row is the durable record, and
 * neither channel failing may lose the lead or bother the visitor.
 */
class EnquiryAlerts
{
    /** @param  array<string, string|null>  $fields  name, email, phone, project, message */
    public static function send(Enquiry $enquiry, array $fields): void
    {
        $recipient = CompanySetting::current()->notification_email
            ?: config('mail.from.address');

        try {
            Notification::route('mail', $recipient)->notify(new EnquiryReceived($fields));
        } catch (Throwable $e) {
            // No enquiry content in the log: it is already safely in the table.
            Log::error('Enquiry email failed', [
                'enquiry_id' => $enquiry->id,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);
        }

        // Its own try/catch: a push failure must not be reported as though
        // the mail failed, or the other way round.
        try {
            Notification::send(User::canSee('enquiries')->get(), new EnquiryReceivedPush($enquiry));
        } catch (Throwable $e) {
            Log::error('Enquiry push failed', [
                'enquiry_id' => $enquiry->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
