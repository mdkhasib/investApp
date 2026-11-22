<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\Investment;
use App\Models\PaymentSchedule;
use App\Services\Money;
use App\Services\Notifier;
use App\Services\RiskService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Daily job: refresh payment statuses and send the three reminders
 * (3 days before, on the due date, when a payment becomes overdue). Each is sent once.
 */
class SendPaymentReminders extends Command
{
    protected $signature = 'invest:send-reminders {--date= : Pretend today is this date (Y-m-d)}';

    protected $description = 'Refresh payment statuses and send due / overdue reminders';

    public function handle(ScheduleService $schedule, Notifier $notifier, RiskService $risk): int
    {
        $today = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : Carbon::today();
        $sent = 0;

        Investment::where('status', 'active')->with(['group.activeMembers', 'business'])->chunkById(100, function ($investments) use ($schedule, $notifier, $today, &$sent) {
            foreach ($investments as $inv) {
                $schedule->refresh($inv, $today);
                $rows = PaymentSchedule::where('investment_id', $inv->id)->where('expected_amount', '>', 0)->get();
                foreach ($rows as $row) {
                    $kind = $this->reminderFor($row, $today);
                    if (! $kind) {
                        continue;
                    }
                    $recipients = $inv->type === 'group'
                        ? $inv->group->activeMembers->pluck('user_id')->filter()->all()
                        : [$inv->user_id];
                    [$title, $body] = $this->text($kind, $inv, $row);
                    $notifier->notifyMany($recipients, 'payment_'.$kind, $title, $body, ['investment_id' => $inv->id, 'group_id' => $inv->group_id, 'schedule_id' => $row->id]);
                    if ($inv->contact_phone && $kind !== 'overdue_contact') {
                        $notifier->sendSms($inv->contact_phone, "Reminder: payment of {$row->expected_amount} for {$inv->title} is due on {$row->due_date->format('d M Y')}.");
                    }
                    $row->forceFill(["reminded_{$kind}_at" => now()])->save();
                    $sent++;
                }
            }
        });

        // Payment track record feeds the risk score, so refresh it every day.
        Business::whereHas('investments')->each(fn ($b) => $risk->recalculate($b));

        $this->info("Reminders sent: $sent");

        return self::SUCCESS;
    }

    private function reminderFor(PaymentSchedule $row, Carbon $today): ?string
    {
        if (in_array($row->status, ['paid', 'late'], true)) {
            return null;
        }
        $days = (int) $today->diffInDays($row->due_date, false);
        if ($days === 3 && ! $row->reminded_3d_at) {
            return '3d';
        }
        if ($days === 0 && ! $row->reminded_due_at) {
            return 'due';
        }
        if ($days < 0 && in_array($row->status, ['overdue', 'missed'], true) && ! $row->reminded_overdue_at) {
            return 'overdue';
        }

        return null;
    }

    /** @return array{0: string, 1: string} */
    private function text(string $kind, Investment $inv, PaymentSchedule $row): array
    {
        $amount = Money::fmt(Money::cents($row->expected_amount));
        $date = $row->due_date->format('d M Y');

        return match ($kind) {
            '3d' => ['Payment due in 3 days', "{$inv->title}: $amount expected on $date."],
            'due' => ['Payment due today', "{$inv->title}: $amount expected today."],
            default => ['Payment overdue', "{$inv->title}: $amount was due on $date and has not been recorded."],
        };
    }
}
