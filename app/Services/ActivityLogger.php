<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function log(
        string $action,
        string $description,
        ?Model $subject = null,
        array $meta = [],
        ?User $user = null,
    ): ActivityLog {
        $request = request();
        $actor = $user ?? Auth::user();

        $log = ActivityLog::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'description' => $description,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'meta' => $meta !== [] ? $meta : null,
            'ip' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 255) : null,
        ]);

        if ($log->id % 200 === 0) {
            $guard = app(StorageGuard::class);
            $guard->trimActivityLogs();
            $guard->trimOrders();
        }

        return $log;
    }
}
