<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildModel;
use App\Models\PaymentModel;
use App\Models\NotificationModel;
use App\Services\GeneratorCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingController extends Controller {
    private function activePaymentsQuery()
    {
        $today = now();

        return PaymentModel::where(function ($query) use ($today) {
            // Tagihan harian hanya berlaku pada hari ketika tagihan dibuat.
            $query->whereNull('due_date')
                ->whereDate('created_at', $today->toDateString());
        })->orWhere(function ($query) use ($today) {
            // Tagihan bulanan aktif selama bulan pada tanggal tenggatnya.
            $query->whereNotNull('due_date')
                ->whereYear('due_date', $today->year)
                ->whereMonth('due_date', $today->month);
        });
    }

    public function children() {
        return response()->json(
            ChildModel::with(['program', 'parent'])
                ->orderBy('child_name')
                ->get()
        );
    }

    public function dashboard() {
        $activePayments = $this->activePaymentsQuery();
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();
        $paidThisMonth = PaymentModel::where('status', 'paid')
            ->whereBetween('paid_at', [$startOfMonth, $endOfMonth]);

        return response()->json([
            // Di UI, transaksi baru berstatus unpaid juga ditampilkan sebagai Menunggu.
            'waiting_verification' => (clone $activePayments)->whereIn('status', [
                'unpaid',
                'waiting_verification',
            ])->count(),
            // Semua transaksi yang belum diterima pegawai masih termasuk belum dibayar.
            // Karena itu status menunggu, unpaid, dan ditolak dihitung di kartu ini.
            'unpaid' => (clone $activePayments)->whereIn('status', [
                'unpaid',
                'waiting_verification',
                'rejected',
            ])->count(),
            'paid_month' => (clone $paidThisMonth)->count(),
            'paid_total' => (float) (clone $paidThisMonth)->sum('nominal'),
            'latest_transactions' => $this->activePaymentsQuery()->with('child')
                ->latest()->limit(5)->get(),
        ]);
    }

    public function index(Request $request) {
        $query = PaymentModel::with(['child.parent', 'child.program'])->latest();

        if (!$request->has('active_only') || $request->boolean('active_only')) {
            $query->where(function ($query) {
                $today = now();

                $query->where(function ($query) use ($today) {
                    $query->whereNull('due_date')
                        ->whereDate('created_at', $today->toDateString());
                })->orWhere(function ($query) use ($today) {
                    $query->whereNotNull('due_date')
                        ->whereYear('due_date', $today->year)
                        ->whereMonth('due_date', $today->month);
                });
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

    public function store(Request $request) {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'nominal' => ['required', 'numeric', 'min:0'],
            'billing_period' => ['nullable', 'string', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'due_time' => ['nullable', 'string', 'max:20'],
            'due_time' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string'],
        ]);

        $payment = DB::transaction(function () use ($validated, $request) {
            $validated['status'] = 'unpaid';
            $validated['is_pay'] = false;
            $validated['is_pending'] = false;
            $validated['created_by_employee_code'] = $request->user()->employee_code;

            $payment = PaymentModel::where('child_code', $validated['child_code'])
                ->whereIn('status', ['unpaid', 'rejected'])
                ->latest()
                ->first();

            if ($payment) {
                $payment->update($validated);
                return $payment->fresh();
            }

            $validated['payment_code'] = (new GeneratorCode())->generateCode('payment_code_seq', 'PYM');
            return PaymentModel::create($validated);
        });

        return response()->json($payment->load('child'), 201);
    }

    public function approve(PaymentModel $payment) {
        if ($payment->status !== 'waiting_verification') {
            return response()->json(['message' => 'Pembayaran belum menunggu verifikasi.'], 422);
        }

        $payment->update([
            'status' => 'paid',
            'is_pay' => true,
            'is_pending' => false,
            'paid_at' => now(),
            'rejection_reason' => null,
            'rejected_at' => null,
        ]);

        return response()->json(['message' => 'Pembayaran berhasil diterima.', 'data' => $payment]);
    }

    public function reject(Request $request, PaymentModel $payment) {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $payment->update([
            'status' => 'rejected',
            'is_pay' => false,
            'is_pending' => false,
            'rejection_reason' => $validated['rejection_reason'],
            'rejected_at' => now(),
        ]);

        $payment->load('child');
        if ($payment->child?->parent_code) {
            NotificationModel::create([
                'parent_code' => $payment->child->parent_code,
                'title' => 'Pembayaran Ditolak',
                'message' => 'Pembayaran tagihan anak ditolak. Alasan: ' . $validated['rejection_reason'],
                'type' => 'payment',
            ]);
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
