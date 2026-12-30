<?php

namespace App\Console\Commands;

use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Services\SmsMail\MailService;
use Carbon\Carbon;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReminderInvoice extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reminder:invoice';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'reminder invoice for tenant';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if (getOption('remainder_status', 0) != REMAINDER_STATUS_ACTIVE) {
            Log::info('auto reminder: reminder status inactive');
            return self::SUCCESS;
        }
        if (getOption('send_email_status', 0) != ACTIVE) {
            return self::SUCCESS;
        }

        $everyDay = getOption('remainder_everyday_status') == REMAINDER_EVERYDAY_STATUS_ACTIVE;
        $reminderDays = array_map('intval', array_filter(array_map('trim', explode(',', (string) getOption('reminder_days')))));
        $today = Carbon::today();
        $mailService = new MailService;
        $sent = 0;

        // Upcoming rent only: invoices due today or later. Overdue rent is chased by the
        // weekly arrears email (one email per tenant, not one per invoice).
        Invoice::query()
            ->with('tenant.user')
            ->where('status', '!=', INVOICE_STATUS_PAID)
            ->whereDate('due_date', '>=', $today)
            ->chunkById(200, function ($invoices) use ($everyDay, $reminderDays, $today, $mailService, &$sent) {
                foreach ($invoices as $invoice) {
                    $daysLeft = $today->diffInDays(Carbon::parse($invoice->due_date));
                    if (!$everyDay && !in_array($daysLeft, $reminderDays, true)) {
                        continue;
                    }
                    // One bad record (deleted tenant, no email) must not stop everyone else's reminder.
                    try {
                        $email = optional(optional($invoice->tenant)->user)->email;
                        if (!$email) {
                            continue;
                        }
                        $this->remind($mailService, $invoice, $email);
                        $sent++;
                    } catch (Exception $e) {
                        Log::warning('auto reminder failed for invoice ' . $invoice->id . ': ' . $e->getMessage());
                    }
                }
            });

        $this->info("Reminders sent: {$sent}");
        return self::SUCCESS;
    }

    private function remind(MailService $mailService, Invoice $invoice, string $email): void
    {
        $ownerUserId = $invoice->owner_user_id;
        $amount = (float) $invoice->amount + (float) $invoice->late_fee;
        $dueDate = Carbon::parse($invoice->due_date)->format('d M Y');
        $month = $invoice->month . ' ' . Carbon::parse($invoice->created_at)->format('Y');

        $template = EmailTemplate::where('owner_user_id', $ownerUserId)->where('category', EMAIL_TEMPLATE_INVOICE)->where('status', ACTIVE)->first();
        if ($template) {
            $content = getEmailTemplate($template->body, [
                '{{amount}}' => cxMoney($amount),
                '{{due_date}}' => $dueDate,
                '{{month}}' => $month,
                '{{invoice_no}}' => $invoice->invoice_no,
                '{{app_name}}' => getOption('app_name'),
            ]);
            $pdf = app(\App\Http\Controllers\BillingDocumentController::class)->generateInvoicePdf($invoice);
            $mailService->sendCustomizeMail([$email], $template->subject, $content, $pdf['data'], $pdf['filename']);
            return;
        }
        $pdf = app(\App\Http\Controllers\BillingDocumentController::class)->generateInvoicePdf($invoice);
        $mailService->sendInvoiceMail(
            [$email],
            __('Payment reminder') . ' ' . $invoice->invoice_no . ' ' . __('due on date') . ' ' . $dueDate,
            __('You have a due invoice'),
            $ownerUserId, __('Payment reminder!'), $amount, $dueDate, $month, $invoice->invoice_no, __('Pending'),
            $pdf['data'], $pdf['filename']
        );
    }
}
