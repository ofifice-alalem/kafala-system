<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePaymentMethodRequest;
use App\Http\Requests\Admin\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PaymentMethodController extends Controller
{
    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request) {
            $method = PaymentMethod::create([
                'name' => $validated['name'],
                'is_active' => $validated['is_active'],
            ]);

            AuditLogger::log(
                action: 'payment_method.created',
                entityType: 'payment_method',
                entityId: $method->id,
                oldValues: null,
                newValues: $method->only(['id', 'name', 'is_active']),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم إضافة طريقة الدفع بنجاح.');
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $paymentMethod, $request) {
            $oldValues = $paymentMethod->only(['id', 'name', 'is_active']);

            $paymentMethod->fill([
                'name' => $validated['name'],
                'is_active' => $validated['is_active'],
            ])->save();

            AuditLogger::log(
                action: 'payment_method.updated',
                entityType: 'payment_method',
                entityId: $paymentMethod->id,
                oldValues: $oldValues,
                newValues: $paymentMethod->only(['id', 'name', 'is_active']),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث طريقة الدفع بنجاح.');
    }
}
