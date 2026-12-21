<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;

/**
 * Leaves a trace of who signs in and out of the admin panel. The password is never logged, and a
 * typed e-mail only as a short hash, since it may be a password typed in the wrong field.
 */
class LogAdminAuthentication
{
    public function handle(Login|Failed|Logout $event): void
    {
        if ($event instanceof Failed) {
            Log::warning('admin.login_failed', $this->context($event->user) + [
                'email_hash' => $event->user ? null : substr(hash('sha256', (string) ($event->credentials['email'] ?? '')), 0, 12),
            ]);

            return;
        }

        Log::info($event instanceof Login ? 'admin.login' : 'admin.logout', $this->context($event->user));
    }

    /**
     * A logout can reach the event without a resolved user, e.g. a session that already expired.
     *
     * @return array{user_id: mixed, ip: string|null}
     */
    private function context(?Authenticatable $user): array
    {
        return ['user_id' => $user?->getAuthIdentifier(), 'ip' => request()->ip()];
    }
}
