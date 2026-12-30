<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(): View
    {
        return view('admin.activity-logs.index', [
            'activityLogs' => ActivityLog::query()
                ->with('actor:id,name,username')
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->paginate(25),
        ]);
    }
}
