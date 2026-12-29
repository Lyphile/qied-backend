<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeNotificationModel;
use App\Models\PaymentHistoryModel;
use App\Models\PaymentModel;
use App\Services\GeneratorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    private function activePaymentsQuery()
    {
        $today = now();

        return PaymentModel::where(function ($activePayments) use ($today) {
            $activePayments->where(function ($query) use ($today) {
                $query->whereNull('due_date')
                    ->whereDate('created_at', $today->toDateString());
            })->orWhere(function ($query) use ($today) {
                $query->whereNotNull('due_date')
                    ->where(function ($monthly) use ($today) {
                        $monthly->where(function ($dueDate) use ($today) {
                            $dueDate->whereYear('due_date', $today->year)
                                ->whereMonth('due_date', $today->month);
                        })->orWhere(function ($createdDate) use ($today) {
                            $createdDate->whereYear('created_at', $today->year)
                                ->whereMonth('created_at', $today->month);
                        });
                    });
            })->orWhere('payment_category', 'initial_fee');
        });
    }

    public function create_payment(Request $request)
    {
        $validated = $request->validate([
            'nominal' => [
                'required',
                'numeric',
                'min:0',
            ],
            'child_code' => [
                'required',
                'string',
                'exists:child,child_code',
            ],
        ]);

        $child = ChildModel::where('child_code', $validated['child_code'])
            ->where('parent_code', $request->user()->parent_code)
            ->firstOrFail();

        $generate = new GeneratorCode;
        $payment_code = $generate->generateCode('payment_code_seq', 'PYM');

        $paymentData = $validated;
        $paymentData['payment_code'] = $payment_code;
        $paymentData['is_pay'] = false;
        $paymentData['is_pending'] = true;
        $paymentData['status'] = 'unpaid';
        $paymentData['payment_category'] = 'billing';

        $child->payments()->create($paymentData);

        return response('', 201);
    }

    public function createInitialFeePayment(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
        ]);

        $child = ChildModel::where('child_code', $validated['child_code'])
            ->where('parent_code', $request->user()->parent_code)
            ->firstOrFail();

        $payment = DB::transaction(function () use ($child) {
            ChildModel::where('child_code', $child->child_code)
                ->lockForUpdate()
                ->firstOrFail();
            $payment = PaymentModel::where('child_code', $child->child_code)
                ->where('payment_category', 'initial_fee')
                ->lockForUpdate()
                ->latest()
                ->first();

            if ($payment) {
                if ($payment->status === 'rejected') {
                    $payment->update([
                        'status' => 'unpaid',
                        'payment_method' => null,
                        'payment_proof' => null,
                        'payment_submitted_at' => null,
                        'rejection_reason' => null,
                        'rejected_at' => null,
                        'paid_at' => null,
                        'is_pay' => false,
                        'is_pending' => false,
                    ]);
                }

                return $payment->fresh(['child.program']);
            }

            return PaymentModel::create([
                'payment_code' => (new GeneratorCode)->generateCode('payment_code_seq', 'PYM'),
                'child_code' => $child->child_code,
                'nominal' => 2000000,
                'payment_category' => 'initial_fee',
                'billing_period' => now()->toDateString(),
                'description' => json_encode([
                    'initial_fee_amount' => 2000000,
                    'fees' => [],
                ]),
                'status' => 'unpaid',
                'is_pay' => false,
                'is_pending' => false,
            ])->load('child.program');
        });

        return response()->json($payment, 200);
    }

    public function fill_payment(Request $request, PaymentModel $payment)
    {
        $validated = $request->validate([
            'payment_method' => [
                'required',
                'string',
            ],
            'payment_proof' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:2048',
            ],
            'payment_type' => ['required', 'in:full,installment'],
            'installment_count' => ['nullable', 'integer', 'in:2,4'],
            'installment_number' => ['nullable', 'integer', 'min:1', 'max:4'],
        ]);

        if ($validated['payment_type'] === 'installment' && empty($validated['installment_count'])) {
            return response()->json(['message' => 'Jumlah cicilan wajib dipilih.'], 422);
        }
        $paymentCategory = $payment->payment_category ?: 'billing';
        $child = ChildModel::where('child_code', $payment->child_code)
            ->where('parent_code', $request->user()->parent_code)
            ->first();
        if (! $child) {
            return response()->json(['message' => 'Pembayaran tidak ditemukan.'], 404);
        }
        if ($payment->status === 'waiting_verification') {
            return response()->json(['message' => 'Pembayaran sedang menunggu verifikasi.'], 422);
        }
        if ($payment->is_pay) {
            return response()->json(['message' => 'Pembayaran sudah lunas.'], 422);
        }
        if ($paymentCategory === 'initial_fee' && $child->initial_fee_paid) {
            return response()->json(['message' => 'Uang pangkal sudah lunas.'], 422);
        }
        $childName = collect(preg_split('/\s+/', trim((string) $child->full_name)))->first() ?: 'anak';

        if ($paymentCategory === 'billing'
            && $validated['payment_type'] === 'installment'
            && strtolower((string) ($child->program?->program_type ?? '')) === 'harian') {
            return response()->json(['message' => 'Program harian tidak mendukung pembayaran cicilan.'], 422);
        }

        $description = json_decode($payment->description ?? '{}', true);
        if (! is_array($description)) {
            $description = [];
        }
        $previousPaymentType = $description['payment_type'] ?? null;
        if ($previousPaymentType !== null &&
            $previousPaymentType !== $validated['payment_type']) {
            return response()->json([
                'message' => 'Jenis pembayaran tidak dapat diubah setelah pembayaran dimulai.',
            ], 422);
        }
        if ($validated['payment_type'] === 'installment' &&
            isset($description['installment_count']) &&
            (int) $description['installment_count'] !== (int) $validated['installment_count']) {
            return response()->json([
                'message' => 'Jumlah cicilan tidak dapat diubah setelah pembayaran dimulai.',
            ], 422);
        }

        if ($paymentCategory === 'billing') {
            $initialFeeAmount = (int) ($description['initial_fee_amount'] ?? 0);
            if ($initialFeeAmount > 0) {
                $payment->nominal = max(
                    0,
                    (int) $payment->nominal - $initialFeeAmount,
                );
                $description['initial_fee_amount'] = 0;
            }
        }
        $description['payment_type'] = $validated['payment_type'];
        $description['installment_count'] = $validated['payment_type'] === 'installment'
            ? (int) $validated['installment_count']
            : 1;
        if ($validated['payment_type'] === 'installment') {
            $installmentNumber = (int) ($validated['installment_number'] ?? 0);
            if ($installmentNumber < 1 || $installmentNumber > (int) $validated['installment_count']) {
                return response()->json(['message' => 'Nomor cicilan tidak valid.'], 422);
            }
            $description['current_installment'] = $installmentNumber;
            $installments = is_array($description['installments'] ?? null) ? $description['installments'] : [];
            $count = (int) $validated['installment_count'];
            $amountPerInstallment = (int) round((int) $payment->nominal / $count);
            for ($index = 1; $index <= (int) $validated['installment_count']; $index++) {
                $installments[$index - 1] = array_merge([
                    'number' => $index,
                    'amount' => $index === $count
                        ? (int) $payment->nominal - ($amountPerInstallment * ($count - 1))
                        : $amountPerInstallment,
                    'status' => 'waiting',
                ], is_array($installments[$index - 1] ?? null) ? $installments[$index - 1] : []);
            }
            if (($installments[$installmentNumber - 1]['status'] ?? 'waiting') === 'paid') {
                return response()->json(['message' => 'Cicilan ini sudah disetujui.'], 422);
            }
            $installments[$installmentNumber - 1]['status'] = 'waiting';
            $description['installments'] = array_values($installments);
        }

        $historyNominal = $payment->nominal;
        if ($validated['payment_type'] === 'installment') {
            $historyNominal = $description['installments'][$installmentNumber - 1]['amount'];
        }

        $payment->update([
            'child_code' => $child->getAttribute('child_code'),
            'nominal' => $payment->nominal,
            'payment_method' => $validated['payment_method'],
            'payment_proof' => $request->file('payment_proof')->store('photo/payment_proof', 'local'),
            'is_pay' => false,
            'is_pending' => true,
            'status' => 'waiting_verification',
            'payment_submitted_at' => now(),
            'rejection_reason' => null,
            'rejected_at' => null,
            'paid_at' => null,
            'description' => json_encode($description),
        ]);

        PaymentHistoryModel::create([
            'payment_code' => $payment->payment_code,
            'payment_category' => $paymentCategory,
            'parent_code' => $request->user()->parent_code,
            'child_code' => $child->child_code,
            'status' => 'waiting_verification',
            'nominal' => $historyNominal,
            'payment_method' => $payment->payment_method,
            'payment_proof' => $payment->payment_proof,
            'payment_type' => $description['payment_type'] ?? null,
            'installment_number' => $description['current_installment'] ?? null,
            'installment_count' => $description['installment_count'] ?? null,
            'billing_period' => $payment->billing_period,
            'due_date' => $payment->due_date,
            'billing_snapshot' => json_encode($description),
            'submitted_at' => $payment->payment_submitted_at,
        ]);

        foreach (EmployeeModel::where('role', 'billing')->where('is_active', true)->get() as $employee) {
            EmployeeNotificationModel::create([
                'employee_code' => $employee->employee_code,
                'title' => 'Pembayaran Masuk',
                'message' => 'Pembayaran dari '.$childName.' menunggu verifikasi.',
                'type' => 'payment',
            ]);
        }

        return response()->json(['message' => 'Bukti pembayaran berhasil dikirim.'], 200);
    }

    public function confirmPayment(PaymentModel $payment)
    {
        $payment->update([
            'is_pay' => true,
            'is_pending' => false,
        ]);

        return response('', 201);
    }

    public function get_payments(Request $request)
    {
        $user = $request->user();

        $payments = $this->activePaymentsQuery()->with(['child.program'])
            ->whereHas('child', function ($query) use ($user) {
                $query->where('parent_code', $user->parent_code);
            })->latest()->get();

        return response()->json($payments);
    }

    public function get_payment_histories(Request $request)
    {
        $histories = PaymentHistoryModel::with('child')
            ->where('parent_code', $request->user()->parent_code)
            ->latest('submitted_at')
            ->get();

        return response()->json($histories);
    }
}
