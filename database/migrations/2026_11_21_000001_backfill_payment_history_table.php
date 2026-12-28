<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $payments = DB::table('payment')->whereNotNull('payment_submitted_at')->get();

        foreach ($payments as $payment) {
            $child = DB::table('child')->where('child_code', $payment->child_code)->first();
            if (!$child) continue;

            $snapshot = json_decode($payment->description ?? '{}', true);
            $snapshot = is_array($snapshot) ? $snapshot : [];
            $type = $snapshot['payment_type'] ?? null;
            $count = $snapshot['installment_count'] ?? null;
            $items = is_array($snapshot['installments'] ?? null) ? $snapshot['installments'] : [];

            if ($type === 'installment' && count($items) > 0) {
                foreach ($items as $item) {
                    if (!is_array($item)) continue;
                    $status = $item['status'] ?? 'waiting_verification';
                    if (!in_array($status, ['paid', 'rejected', 'waiting_verification'], true)) continue;

                    DB::table('payment_history')->insert([
                        'payment_code' => $payment->payment_code,
                        'parent_code' => $child->parent_code,
                        'child_code' => $payment->child_code,
                        'status' => $status,
                        'nominal' => $payment->nominal,
                        'payment_method' => $payment->payment_method,
                        'payment_proof' => $payment->payment_proof,
                        'payment_type' => $type,
                        'installment_number' => $item['number'] ?? null,
                        'installment_count' => $count,
                        'billing_period' => $payment->billing_period,
                        'due_date' => $payment->due_date,
                        'billing_snapshot' => json_encode($snapshot),
                        'submitted_at' => $payment->payment_submitted_at,
                        'verified_at' => $status === 'paid' ? $payment->paid_at : ($status === 'rejected' ? $payment->rejected_at : null),
                        'rejection_reason' => $status === 'rejected' ? $payment->rejection_reason : null,
                        'created_at' => $payment->created_at,
                        'updated_at' => $payment->updated_at,
                    ]);
                }
                continue;
            }

            DB::table('payment_history')->insert([
                'payment_code' => $payment->payment_code,
                'parent_code' => $child->parent_code,
                'child_code' => $payment->child_code,
                'status' => $payment->status === 'paid' ? 'paid' : ($payment->status === 'rejected' ? 'rejected' : 'waiting_verification'),
                'nominal' => $payment->nominal,
                'payment_method' => $payment->payment_method,
                'payment_proof' => $payment->payment_proof,
                'payment_type' => $type,
                'installment_count' => $count,
                'billing_period' => $payment->billing_period,
                'due_date' => $payment->due_date,
                'billing_snapshot' => json_encode($snapshot),
                'submitted_at' => $payment->payment_submitted_at,
                'verified_at' => $payment->status === 'paid' ? $payment->paid_at : ($payment->status === 'rejected' ? $payment->rejected_at : null),
                'rejection_reason' => $payment->status === 'rejected' ? $payment->rejection_reason : null,
                'created_at' => $payment->created_at,
                'updated_at' => $payment->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payment_history')->truncate();
    }
};
