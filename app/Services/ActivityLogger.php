<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public function log(string $action, Model $subject, ?array $oldValues = null, ?array $newValues = null, ?int $userId = null): ActivityLog
    {
        $ip = app()->bound('request') ? request()->ip() : null;

        return ActivityLog::query()->create([
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip' => $ip ? substr((string) $ip, 0, 45) : null,
            'created_at' => now(),
        ]);
    }
}
