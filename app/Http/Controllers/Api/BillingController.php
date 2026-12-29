<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use App\Models\PaymentModel;
use App\Models\PaymentHistoryModel;
use App\Models\NotificationModel;
use App\Services\GeneratorCode;
use App\Services\ParentNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingController extends Controller {
    private function activePaymentsQuery()
    {
        $today = now();

        return PaymentModel::where(function ($activePayments) use ($today) {
            $activePayments->where(function ($query) use ($today) {
                // Tagihan harian hanya berlaku pada hari ketika tagihan dibuat.
                $query->whereNull('due_date')
                    ->whereDate('created_at', $today->toDateString());
            })->orWhere(function ($query) use ($today) {
                // Tagihan bulanan aktif selama bulan pada tanggal tenggatnya.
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

    public function children() {
        return response()->json(
            ChildModel::with(['program', 'health', 'parent', 'pickup'])
                ->withExists([
                    'payments as initial_fee_paid_from_payment' => fn ($query) => $query
                        ->where('payment_category', 'initial_fee')
                        ->where('status', 'paid'),
                ])
                ->orderBy('child_name')
                ->get()
        );
    }

    public function transactionEntries()
    {
        $payments = $this->activePaymentsQuery()
            ->with(['child.parent', 'child.program'])
            ->get();
        $paymentsByCode = $payments->keyBy('payment_code');

        if ($paymentsByCode->isEmpty()) {
            return response()->json(['data' => []]);
        }

        $histories = PaymentHistoryModel::with(['child.parent', 'child.program'])
            ->whereIn('payment_code', $paymentsByCode->keys())
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->get();
        $historyPaymentCodes = $histories->pluck('payment_code')->unique();
        $entries = $histories
            ->map(fn ($history) => $this->transactionHistoryData(
                $history,
                $paymentsByCode->get($history->payment_code),
            ))
            ->all();

        foreach ($payments->whereNotIn('payment_code', $historyPaymentCodes) as $payment) {
            $entry = $payment->toArray();
            $entry['transaction_id'] = null;
            $entries[] = $entry;
        }

        usort($entries, function (array $first, array $second): int {
            $firstDate = strtotime(
                (string) ($first['payment_submitted_at'] ?? $first['created_at'] ?? ''),
            ) ?: 0;
            $secondDate = strtotime(
                (string) ($second['payment_submitted_at'] ?? $second['created_at'] ?? ''),
            ) ?: 0;

            return $secondDate <=> $firstDate;
        });

        return response()->json(['data' => $entries]);
    }

    public function transactionEntry(PaymentHistoryModel $history)
    {
        $payment = PaymentModel::with(['child.parent', 'child.program'])
            ->findOrFail($history->payment_code);
        $history->load(['child.parent', 'child.program']);

        return response()->json($this->transactionHistoryData($history, $payment));
    }

    private function transactionHistoryData(
        PaymentHistoryModel $history,
        PaymentModel $payment,
    ): array {
        $entry = $payment->toArray();
        $entry['transaction_id'] = $history->getKey();
        $entry['status'] = $history->status;
        $entry['payment_category'] = $history->payment_category
            ?: ($payment->payment_category ?: 'billing');
        $entry['nominal'] = $history->nominal ?? $payment->nominal;
        $entry['payment_method'] = $history->payment_method;
        $entry['payment_proof'] = $history->payment_proof;
        $entry['payment_type'] = $history->payment_type;
        $entry['installment_number'] = $history->installment_number;
        $entry['installment_count'] = $history->installment_count;
        $entry['billing_period'] = $history->billing_period ?? $payment->billing_period;
        $entry['due_date'] = $history->due_date ?? $payment->due_date;
        $entry['description'] = $history->billing_snapshot ?: $payment->description;
        $entry['payment_submitted_at'] = $history->submitted_at;
        $entry['paid_at'] = $history->status === 'paid' ? $history->verified_at : null;
        $entry['rejected_at'] = $history->status === 'rejected' ? $history->verified_at : null;
        $entry['rejection_reason'] = $history->rejection_reason;
        $entry['updated_at'] = $history->updated_at;

        if ($history->child !== null) {
            $entry['child'] = $history->child->toArray();
        }

        return $entry;
    }

    public function dashboard() {
        $activePayments = $this->activePaymentsQuery();
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();
        $paidThisMonth = PaymentModel::where('status', 'paid')
            ->whereBetween('paid_at', [$startOfMonth, $endOfMonth]);

        return response()->json([
            'waiting_verification' => (clone $activePayments)
                ->where('status', 'waiting_verification')->count(),
            'unpaid' => (clone $activePayments)->whereIn('status', [
                'unpaid',
                'rejected',
            ])->count(),
            'paid_month' => (clone $paidThisMonth)->count(),
            'paid_total' => (int) round(
                (float) (clone $paidThisMonth)->sum(
                    DB::raw('CAST(nominal AS DECIMAL(15,2))')
                )
            ),
            'latest_transactions' => $this->activePaymentsQuery()->with('child')
                ->latest()->limit(5)->get(),
        ]);
    }

    public function index(Request $request) {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'status' => ['nullable', 'string', 'max:40'],
        ]);

        $query = PaymentModel::with(['child.parent', 'child.program'])
            ->withExists([
                'histories as has_payment_started',
            ])
            ->latest();

        if (!$request->has('active_only') || $request->boolean('active_only')) {
            $query->where(function ($query) {
                $today = now();

                $query->where(function ($query) use ($today) {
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

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($builder) use ($search) {
                $builder->where('payment_code', 'like', "%{$search}%")
                    ->orWhereHas('child', function ($childQuery) use ($search) {
                        $childQuery->where('child_name', 'like', "%{$search}%")
                            ->orWhere('child_code', 'like', "%{$search}%");
                    });
            });
        }

        return response()->json($query->paginate(min($request->integer('per_page', 20), 1000)));
    }

    public function show(PaymentModel $payment) {
        return response()->json($payment->load(['child.parent', 'child.program']));
    }

    public function installments(PaymentModel $payment) {
        return response()->json([
            'data' => PaymentHistoryModel::where('payment_code', $payment->payment_code)
                ->whereIn('status', ['waiting_verification', 'paid', 'rejected'])
                ->orderBy('installment_number')
                ->orderByDesc('submitted_at')
                ->get(),
        ]);
    }

    public function store(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'nominal' => ['required', 'numeric', 'min:0'],
            'billing_period' => ['nullable', 'string', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'description' => ['nullable', 'string', 'max:20000', 'json'],
        ]);

        $payment = DB::transaction(function () use ($validated, $request) {
            $validated['status'] = 'unpaid';
            $validated['payment_category'] = 'billing';
            $validated['is_pay'] = false;
            $validated['is_pending'] = false;
            $validated['created_by_employee_code'] = $request->user()->employee_code;

            $payment = PaymentModel::where('child_code', $validated['child_code'])
                ->where('payment_category', 'billing')
                ->whereIn('status', ['unpaid', 'rejected'])
                ->latest()
                ->first();

            if ($payment) {
                if ($payment->histories()->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'payment' => 'Tagihan tidak dapat diubah setelah pembayaran dimulai.',
                    ]);
                }

                $payment->update($validated);
                return $payment->fresh();
            }

            $validated['payment_code'] = (new GeneratorCode())->generateCode('payment_code_seq', 'PYM');
            return PaymentModel::create($validated);
        });

        $payment->load('child');
        $childName = ParentNotificationService::firstName($payment->child?->child_name);
        ParentNotificationService::personal(
            $payment->child,
            "Tagihan {$childName} telah dibuat",
            'Silakan periksa detail tagihan dan lakukan pembayaran.',
            'billing',
        );

        return response()->json($payment, 201);
    }

    public function destroy(PaymentModel $payment) {
        if ($payment->histories()->exists()) {
            return response()->json([
                'message' => 'Tagihan tidak dapat dihapus setelah pembayaran dimulai.',
            ], 422);
        }

        DB::transaction(function () use ($payment) {
            PaymentHistoryModel::where('payment_code', $payment->payment_code)->delete();
            $payment->delete();
        });

        return response()->json(['message' => 'Tagihan berhasil dihapus.']);
    }

    public function approveTransaction(PaymentHistoryModel $history)
    {
        if ($history->status !== 'waiting_verification') {
            return response()->json(['message' => 'Pembayaran tidak menunggu verifikasi.'], 422);
        }

        $payment = PaymentModel::whereKey($history->payment_code)->firstOrFail();
        $description = json_decode($payment->description ?? '{}', true);
        if (!is_array($description)) {
            $description = [];
        }

        $installments = is_array($description['installments'] ?? null)
            ? $description['installments']
            : [];
        $installmentCount = (int) $history->installment_count;
        $installmentNumber = (int) $history->installment_number;
        $isInstallment = $history->payment_type === 'installment'
            && $installmentCount > 1
            && $installmentNumber > 0
            && $installmentNumber <= $installmentCount;
        if ($history->payment_type === 'installment' && !$isInstallment) {
            return response()->json(['message' => 'Data cicilan tidak valid.'], 422);
        }

        if ($isInstallment) {
            while (count($installments) < $installmentCount) {
                $index = count($installments) + 1;
                $installments[] = ['number' => $index, 'status' => 'waiting'];
            }
            $installments[$installmentNumber - 1]['status'] = 'paid';
            $installments[$installmentNumber - 1]['paid_at'] = now()->toDateTimeString();
            $description['installments'] = array_values($installments);
            $description['current_installment'] = $installmentNumber;
            $description['installment_count'] = $installmentCount;
            $allInstallmentsPaid = collect($installments)
                ->take($installmentCount)
                ->every(fn ($item) => ($item['status'] ?? null) === 'paid');
        } else {
            $allInstallmentsPaid = true;
        }

        $category = $history->payment_category
            ?: ($payment->payment_category ?: 'billing');
        $initialFeeFullyPaid = $category === 'initial_fee'
            && (!$isInstallment || $allInstallmentsPaid);
        $verifiedAt = now();

        DB::transaction(function () use (
            $history,
            $payment,
            $description,
            $category,
            $isInstallment,
            $allInstallmentsPaid,
            $initialFeeFullyPaid,
            $verifiedAt,
        ): void {
            $history->update([
                'status' => 'paid',
                'verified_at' => $verifiedAt,
                'rejection_reason' => null,
            ]);
            $payment->update([
                'status' => $category === 'initial_fee' && $isInstallment && !$allInstallmentsPaid
                    ? 'unpaid'
                    : 'paid',
                'is_pay' => !$isInstallment || $allInstallmentsPaid,
                'is_pending' => false,
                'paid_at' => $isInstallment && !$allInstallmentsPaid
                    ? null
                    : $verifiedAt,
                'rejection_reason' => null,
                'rejected_at' => null,
                'description' => json_encode($description),
            ]);

            if ($initialFeeFullyPaid) {
                ChildModel::where('child_code', $payment->child_code)
                    ->update(['initial_fee_paid' => true]);

                $billingPayments = PaymentModel::where('child_code', $payment->child_code)
                    ->where('payment_category', 'billing')
                    ->whereIn('status', ['unpaid', 'rejected'])
                    ->get();

                foreach ($billingPayments as $billingPayment) {
                    $billingDescription = json_decode(
                        $billingPayment->description ?? '{}',
                        true,
                    );
                    if (!is_array($billingDescription)) {
                        continue;
                    }

                    $initialFeeAmount = (int) ($billingDescription['initial_fee_amount'] ?? 0);
                    if ($initialFeeAmount <= 0) {
                        continue;
                    }

                    $billingPayment->update([
                        'nominal' => max(
                            0,
                            (int) $billingPayment->nominal - $initialFeeAmount,
                        ),
                        'description' => json_encode(array_merge(
                            $billingDescription,
                            ['initial_fee_amount' => 0],
                        )),
                    ]);
                }
            }
        });

        $payment->refresh()->load('child');
        $childName = ParentNotificationService::firstName($payment->child?->child_name);
        ParentNotificationService::personal(
            $payment->child,
            "Pembayaran tagihan {$childName} diterima",
            "Pembayaran tagihan untuk {$childName} berhasil dikonfirmasi. Terima kasih telah melakukan pembayaran.",
            'payment',
        );

        return response()->json(['message' => 'Pembayaran berhasil diterima.', 'data' => $payment]);
    }

    public function rejectTransaction(Request $request, PaymentHistoryModel $history)
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        if ($history->status !== 'waiting_verification') {
            return response()->json(['message' => 'Pembayaran tidak menunggu verifikasi.'], 422);
        }

        return $this->rejectIncomingPayment($history, $validated['rejection_reason']);
    }

    private function rejectIncomingPayment(
        PaymentHistoryModel $history,
        string $rejectionReason,
    ) {
        $payment = PaymentModel::whereKey($history->payment_code)->firstOrFail();
        $description = json_decode($payment->description ?? '{}', true);
        if (!is_array($description)) {
            $description = [];
        }

        $installmentNumber = (int) $history->installment_number;
        $installments = is_array($description['installments'] ?? null)
            ? $description['installments']
            : [];
        if ($installmentNumber > 0 && isset($installments[$installmentNumber - 1])) {
            $installments[$installmentNumber - 1]['status'] = 'rejected';
            $description['installments'] = array_values($installments);
        }

        $verifiedAt = now();
        DB::transaction(function () use (
            $history,
            $payment,
            $description,
            $rejectionReason,
            $verifiedAt,
        ): void {
            $history->update([
                'status' => 'rejected',
                'rejection_reason' => $rejectionReason,
                'verified_at' => $verifiedAt,
            ]);
            $payment->update([
                'status' => 'rejected',
                'is_pay' => false,
                'is_pending' => false,
                'rejection_reason' => $rejectionReason,
                'rejected_at' => $verifiedAt,
                'description' => json_encode($description),
            ]);
        });

        $payment->refresh()->load('child');
        if ($payment->child?->parent_code) {
            ParentNotificationService::personal(
                $payment->child,
                'Pembayaran tagihan ' . ParentNotificationService::firstName($payment->child->child_name) . ' ditolak',
                $rejectionReason,
                'payment',
            );
        }

        return response()->json(['message' => 'Pembayaran berhasil ditolak.', 'data' => $payment]);
    }

    public function approve(PaymentModel $payment) {
        if ($payment->status !== 'waiting_verification') {
            return response()->json(['message' => 'Pembayaran belum menunggu verifikasi.'], 422);
        }

        $history = PaymentHistoryModel::where('payment_code', $payment->payment_code)
            ->where('status', 'waiting_verification')
            ->latest('submitted_at')
            ->first();
        if ($history !== null) {
            return $this->approveTransaction($history);
        }

        $description = json_decode($payment->description ?? '{}', true);
        if (!is_array($description)) {
            $description = [];
        }
        $installments = is_array($description['installments'] ?? null) ? $description['installments'] : [];
        $currentInstallment = (int) ($description['current_installment'] ?? 0);
        if ($currentInstallment > 0 && isset($installments[$currentInstallment - 1])) {
            $installments[$currentInstallment - 1]['status'] = 'paid';
            $installments[$currentInstallment - 1]['paid_at'] = now()->toDateTimeString();
            $description['installments'] = array_values($installments);
        }
        $hasInstallments = count($installments) > 1;
        $allInstallmentsPaid = $hasInstallments && collect($installments)->every(fn ($item) => ($item['status'] ?? null) === 'paid');
        $initialFeeFullyPaid = $payment->payment_category === 'initial_fee'
            && (!$hasInstallments || $allInstallmentsPaid);

        DB::transaction(function () use (
            $payment,
            $description,
            $hasInstallments,
            $allInstallmentsPaid,
            $initialFeeFullyPaid,
        ): void {
            $payment->update([
                'status' => $payment->payment_category === 'initial_fee'
                    && $hasInstallments
                    && !$allInstallmentsPaid
                    ? 'unpaid'
                    : 'paid',
                'is_pay' => !$hasInstallments || $allInstallmentsPaid,
                'is_pending' => false,
                'paid_at' => $payment->payment_category === 'initial_fee'
                    && $hasInstallments
                    && !$allInstallmentsPaid
                    ? null
                    : now(),
                'rejection_reason' => null,
                'rejected_at' => null,
                'description' => json_encode($description),
            ]);

            if ($initialFeeFullyPaid) {
                ChildModel::where('child_code', $payment->child_code)
                    ->update(['initial_fee_paid' => true]);

                $billingPayments = PaymentModel::where('child_code', $payment->child_code)
                    ->where('payment_category', 'billing')
                    ->whereIn('status', ['unpaid', 'rejected'])
                    ->get();

                foreach ($billingPayments as $billingPayment) {
                    $billingDescription = json_decode(
                        $billingPayment->description ?? '{}',
                        true,
                    );
                    if (!is_array($billingDescription)) {
                        continue;
                    }

                    $initialFeeAmount = (int) ($billingDescription['initial_fee_amount'] ?? 0);
                    if ($initialFeeAmount <= 0) {
                        continue;
                    }

                    $billingPayment->update([
                        'nominal' => max(
                            0,
                            (int) $billingPayment->nominal - $initialFeeAmount,
                        ),
                        'description' => json_encode(array_merge(
                            $billingDescription,
                            ['initial_fee_amount' => 0],
                        )),
                    ]);
                }
            }

            $history = PaymentHistoryModel::where('payment_code', $payment->payment_code)
                ->where('status', 'waiting_verification')
                ->latest()
                ->first();
            $history?->update([
                'status' => 'paid',
                'verified_at' => now(),
            ]);
        });

        $payment->load('child');
        $childName = ParentNotificationService::firstName($payment->child?->child_name);
        ParentNotificationService::personal(
            $payment->child,
            "Pembayaran tagihan {$childName} diterima",
            "Pembayaran tagihan untuk {$childName} berhasil dikonfirmasi. Terima kasih telah melakukan pembayaran.",
            'payment',
        );

        return response()->json(['message' => 'Pembayaran berhasil diterima.', 'data' => $payment]);
    }

    public function reject(Request $request, PaymentModel $payment) {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $history = PaymentHistoryModel::where('payment_code', $payment->payment_code)
            ->where('status', 'waiting_verification')
            ->latest('submitted_at')
            ->first();
        if ($history !== null) {
            return $this->rejectIncomingPayment($history, $validated['rejection_reason']);
        }

        $description = json_decode($payment->description ?? '{}', true);
        if (!is_array($description)) {
            $description = [];
        }
        $installments = is_array($description['installments'] ?? null) ? $description['installments'] : [];
        $currentInstallment = (int) ($description['current_installment'] ?? 0);
        if ($currentInstallment > 0 && isset($installments[$currentInstallment - 1])) {
            $installments[$currentInstallment - 1]['status'] = 'rejected';
            $description['installments'] = array_values($installments);
        }

        $payment->update([
            'status' => 'rejected',
            'is_pay' => false,
            'is_pending' => false,
            'rejection_reason' => $validated['rejection_reason'],
            'rejected_at' => now(),
            'description' => json_encode($description),
        ]);

        $history = PaymentHistoryModel::where('payment_code', $payment->payment_code)
            ->where('status', 'waiting_verification')
            ->latest()
            ->first();
        $history?->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'verified_at' => now(),
        ]);

        $payment->load('child');
        if ($payment->child?->parent_code) {
            ParentNotificationService::personal(
                $payment->child,
                'Pembayaran tagihan ' . ParentNotificationService::firstName($payment->child->child_name) . ' ditolak',
                $validated['rejection_reason'],
                'payment',
            );
        }

        return response()->json(['message' => 'Pembayaran berhasil ditolak.', 'data' => $payment]);
    }

    public function export(Request $request) {
        $range = $request->string('range')->toString();
        $days = match ($range) {
            '1 minggu terakhir' => 7,
            '1 bulan terakhir' => 30,
            '6 bulan terakhir' => 183,
            '1 tahun terakhir' => 365,
            default => null,
        };

        $query = PaymentModel::with('child')->latest();
        if ($days !== null) {
            $query->where('created_at', '>=', now()->subDays($days));
        }
        $payments = $query->get();
        if ($request->filled('child_code')) {
            $payments = $payments->where('child_code', $request->string('child_code')->toString())->values();
        }

        if (strtoupper($request->string('format')->toString()) === 'PDF') {
            return response($this->buildPdfReport($payments), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="laporan-transaksi-' . now()->format('YmdHis') . '.pdf"',
            ]);
        }

        $filename = 'laporan-transaksi-' . now()->format('YmdHis') . '.csv';

        return response()->streamDownload(function () use ($payments) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Kode', 'Anak', 'Nominal', 'Status', 'Metode Pembayaran', 'Tanggal']);

            foreach ($payments as $payment) {
                fputcsv($output, [
                    $payment->payment_code,
                    $payment->child?->child_name,
                    $payment->nominal,
                    $payment->status,
                    $payment->payment_method,
                    $payment->created_at?->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function buildPdfReport($payments): string {
        $lines = [
            'LAPORAN TRANSAKSI DAYCARE',
            'Dibuat: ' . now()->format('d/m/Y H:i'),
            '',
            'Kode | Anak | Nominal | Status | Tanggal',
        ];

        foreach ($payments as $payment) {
            $lines[] = sprintf(
                '%s | %s | Rp %s | %s | %s',
                $payment->payment_code ?? '-',
                $payment->child?->child_name ?? '-',
                number_format((float) $payment->nominal, 0, ',', '.'),
                $payment->status ?? '-',
                $payment->created_at?->format('d/m/Y H:i') ?? '-',
            );
        }

        $pages = array_chunk($lines, 42);
        if ($pages === []) {
            $pages = [['LAPORAN TRANSAKSI DAYCARE', 'Tidak ada transaksi.']];
        }
        $objects = [];
        $pageReferences = [];
        $objectNumber = 3;

        foreach ($pages as $pageLines) {
            $content = "BT\n/F1 10 Tf\n40 750 Td\n";
            foreach ($pageLines as $index => $line) {
                if ($index > 0) {
                    $content .= "0 -16 Td\n";
                }
                $content .= '(' . $this->escapePdfText($line) . ") Tj\n";
            }
            $content .= "ET\n";

            $contentObject = $objectNumber++;
            $pageObject = $objectNumber++;
            $objects[$contentObject] = "<< /Length " . strlen($content) . " >>\nstream\n{$content}endstream";
            $objects[$pageObject] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentObject} 0 R /Resources << /Font << /F1 " . (3 + (count($pages) * 2)) . " 0 R >> >> >>";
            $pageReferences[] = $pageObject . ' 0 R';
        }

        $fontObject = 3 + (count($pages) * 2);
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageReferences) . '] /Count ' . count($pageReferences) . ' >>';
        $objects[$fontObject] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($number = 1; $number <= count($objects); $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private function escapePdfText(string $text): string {
        $text = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: $text;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
