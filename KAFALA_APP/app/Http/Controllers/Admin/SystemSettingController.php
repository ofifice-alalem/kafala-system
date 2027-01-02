<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSystemSettingRequest;
use App\Models\PaymentMethod;
use App\Models\SystemSetting;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function index(): Response
    {
        $settings = SystemSetting::query()
            ->orderBy('key')
            ->limit(200)
            ->get(['id', 'key', 'value', 'description', 'updated_at']);

        $paymentMethods = PaymentMethod::query()
            ->orderBy('name')
            ->limit(100)
            ->get(['id', 'name', 'is_active', 'created_at']);

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
            'paymentMethods' => $paymentMethods,
        ]);
    }

    public function update(UpdateSystemSettingRequest $request, SystemSetting $setting): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $setting, $request) {
            $oldValues = $setting->only(['id', 'key', 'value', 'description']);

            $setting->fill([
                'value' => $validated['value'],
                'description' => array_key_exists('description', $validated) ? $validated['description'] : $setting->description,
                'updated_by' => $request->user()?->id,
            ])->save();

            AuditLogger::log(
                action: 'setting.updated',
                entityType: 'system_setting',
                entityId: $setting->id,
                oldValues: $oldValues,
                newValues: $setting->only(['id', 'key', 'value', 'description']),
                userId: $request->user()?->id,
                ipAddress: $request->ip(),
            );
        });

        return back()->with('success', 'تم تحديث الإعداد بنجاح.');
    }
}
