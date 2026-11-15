<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PaymentModel;
use App\Models\ChildModel;
use App\Services\GeneratorCode;

class PaymentController extends Controller {
    public function create_payment(Request $request) {
        $validated = $request->validate([
            'nominal' => [
                'required',
                'numeric',
                'min:0'
            ],
            'child_code' => [
                'required',
                'string',
                'exists:child,child_code'
            ]
        ]);

        $child = ChildModel::where('child_code', $validated['child_code'])
            ->where('parent_code', $request->user()->parent_code)
            ->firstOrFail();

        $generate = new GeneratorCode();
        $payment_code = $generate->generateCode('payment_code_seq', 'PYM');

        $paymentData = $validated;
        $paymentData['payment_code'] = $payment_code;
        $paymentData['is_pay'] = false;
        $paymentData['is_pending'] = true;
        $paymentData['status'] = 'unpaid';

        $child->payments()->create($paymentData);

        return response('', 201);
    }

    public function fill_payment(Request $request, PaymentModel $payment) {
        $validated = $request->validate([
            'payment_method' => [
                'required',
                'string'
            ],
            'payment_proof' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:2048'
            ]
        ]);

        $child = ChildModel::where('child_code', $payment->child_code)
            ->where('parent_code', $request->user()->parent_code)
            ->first();
        if (!$child) {
            return response()->json(['message' => 'Pembayaran tidak ditemukan.'], 404);
        }

        $payment->update([
            'child_code' => $child->getAttribute('child_code'),
            'payment_method' => $validated['payment_method'],
            'payment_proof' => $request->file('payment_proof')->store('photo/payment_proof','public'),
            'is_pay' => false,
            'is_pending' => true,
            'status' => 'waiting_verification',
            'payment_submitted_at' => now(),
            'rejection_reason' => null,
            'rejected_at' => null,
            'paid_at' => null,
        ]);

        return response()->json(['message' => 'Bukti pembayaran berhasil dikirim.'], 200);
    }

    public function confirmPayment(PaymentModel $payment) {
        $payment->update([
            'is_pay' => true,
            'is_pending' => false
        ]);

        return response('', 201);
    }

    public function get_payments(Request $request) {
        $user = $request->user();

        $payments = PaymentModel::with(['child.program'])
            ->whereHas('child', function($query) use ($user) {
            $query->where('parent_code', $user->parent_code);
        })->latest()->get();

        return response()->json($payments);
    }
}
