<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $action = trim((string) $request->query('action', ''));
        $entityType = trim((string) $request->query('entity_type', ''));
        $userId = $request->query('user_id');

        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when($action !== '', fn ($q) => $q->where('action', 'like', "%{$action}%"))
            ->when($entityType !== '', fn ($q) => $q->where('entity_type', $entityType))
            ->when($userId !== null && $userId !== '', fn ($q) => $q->where('user_id', (int) $userId))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $users = User::query()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->limit(200)
            ->get();

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs' => $logs,
            'users' => $users,
            'filters' => [
                'action' => $action,
                'entity_type' => $entityType,
                'user_id' => $userId !== null ? (string) $userId : '',
            ],
        ]);
    }
}
