<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with('actor:id,username,name')
            ->when($request->query('action'), fn ($q, $action) => $q->where('action', $action))
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('target_username', 'like', "%{$search}%")
                        ->orWhereHas('actor', fn ($actor) => $actor->where('username', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('id')
            ->paginate(50);

        return response()->json(['logs' => $logs]);
    }
}