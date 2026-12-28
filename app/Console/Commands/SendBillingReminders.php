<?php

namespace App\Console\Commands;

use App\Models\NotificationModel;
use App\Models\PaymentModel;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendBillingReminders extends Command
{
    protected $signature = 'notifications:billing-reminders';

    protected $description = 'Kirim pengingat tenggat pembayaran kepada orang tua';

    public function handle(): int
    {
        $now = now();

        PaymentModel::with(['child.program'])
            ->whereNotIn('status', ['paid'])
            ->where('is_pay', false)
            ->get()
            ->each(function (PaymentModel $payment) use ($now): void {
                $child = $payment->child;
                if (!$child?->parent_code) {
                    return;
                }

                $program = strtolower((string) ($child->program?->program_type ?? ''));
                $childName = trim(explode(' ', trim((string) $child->child_name))[0] ?? 'Anak');
                $type = null;

                if ($program === 'bulanan' && $payment->due_date) {
                    $days = $now->startOfDay()->diffInDays($payment->due_date->startOfDay(), false);
                    if ($days === 3) {
                        $type = 'billing_reminder_3_days_' . $payment->payment_code;
                    } elseif ($days === 1) {
                        $type = 'billing_reminder_1_day_' . $payment->payment_code;
                    }
                }

                if ($program === 'harian' && $payment->due_time) {
                    $due = Carbon::today()->setTimeFromTimeString((string) $payment->due_time);
                    $minutes = $now->diffInMinutes($due, false);
                    if ($minutes > 0 && $minutes <= 180) {
                        $type = 'billing_reminder_3_hours_' . $payment->payment_code . '_' . $now->toDateString();
                    }
                }

                if ($type === null || NotificationModel::where('parent_code', $child->parent_code)
                    ->where('type', $type)
                    ->exists()) {
                    return;
                }

                NotificationModel::create([
                    'parent_code' => $child->parent_code,
                    'title' => 'Tenggat pembayaran sudah dekat',
                    'message' => 'Harap lakukan pembayaran segera sebelum waktu pembayaran lewat.',
                    'type' => $type,
                ]);
            });

        return self::SUCCESS;
    }
}
