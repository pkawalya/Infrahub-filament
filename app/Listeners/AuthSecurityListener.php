<?php

namespace App\Listeners;

use App\Mail\RecordNotificationMail;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class AuthSecurityListener
{
    /**
     * Handle login events.
     */
    public function onLogin(Login $event): void
    {
        /** @var User $user */
        $user = $event->user;
        $ip = request()->ip();
        $agent = substr(request()->userAgent() ?? '', 0, 500);

        // ── Record to DB ──────────────────────────────────
        $this->recordActivity([
            'user_id' => $user->id,
            'email' => $user->email,
            'ip_address' => $ip,
            'user_agent' => $agent,
            'status' => 'success',
            'metadata' => json_encode([
                'company_id' => $user->company_id,
                'user_type' => $user->user_type,
            ]),
        ]);

        // ── Record to log ─────────────────────────────────
        Log::channel('security')->info('LOGIN_SUCCESS', [
            'user_id' => $user->id,
            'email' => $user->email,
            'company_id' => $user->company_id,
            'ip' => $ip,
            'user_agent' => substr($agent, 0, 200),
        ]);

        // ── Update last_login_at ──────────────────────────
        $user->updateQuietly(['last_login_at' => now()]);
        UserInvitation::settle($user);

        // ── Detect new IP for this user ───────────────────
        $knownIps = Cache::get("user_ips:{$user->id}", []);
        if (! in_array($ip, $knownIps)) {
            if (! empty($knownIps)) {
                Log::channel('security')->warning('NEW_IP_LOGIN', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'new_ip' => $ip,
                    'known_ips' => $knownIps,
                ]);
            }
            $knownIps[] = $ip;
            Cache::put("user_ips:{$user->id}", array_slice($knownIps, -10), now()->addDays(90));
        }

        // Clear failed attempts on success
        Cache::forget('login_fails:'.strtolower($user->email));
    }

    /**
     * Handle failed login attempts.
     */
    public function onFailed(Failed $event): void
    {
        $email = strtolower((string) ($event->credentials['email'] ?? 'unknown'));
        $ip = request()->ip();
        $agent = substr(request()->userAgent() ?? '', 0, 500);

        // Determine the reason for failure
        $reason = 'wrong_password';
        $user = User::withoutGlobalScopes()->where('email', $email)->first();
        if (! $user) {
            $reason = 'user_not_found';
        } elseif (! $user->is_active) {
            $reason = 'user_disabled';
        } elseif ($user->company_id && $user->company && ! $user->company->is_active) {
            $reason = 'company_suspended';
        }

        // ── Record to DB ──────────────────────────────────
        $this->recordActivity([
            'user_id' => $user?->id,
            'email' => $email,
            'ip_address' => $ip,
            'user_agent' => $agent,
            'status' => 'failed',
            'failure_reason' => $reason,
            'metadata' => json_encode([
                'company_id' => $user?->company_id,
            ]),
        ]);

        // ── Record to log ─────────────────────────────────
        Log::channel('security')->warning('LOGIN_FAILED', [
            'email' => $email,
            'ip' => $ip,
            'reason' => $reason,
            'user_agent' => substr($agent, 0, 200),
        ]);

        // Track failures in the last hour. The account itself is never locked: anyone who
        // knows an email address could then shut its owner out. Guessing is slowed down
        // on the sign-in page (SecureLogin) and stopped by the emailed code.
        $key = "login_fails:{$email}";
        Cache::add($key, 0, now()->addHour());
        $fails = (int) Cache::increment($key);

        if ($fails === (int) config('security.login.max_attempts', 5)) {
            Log::channel('security')->critical('BRUTE_FORCE_DETECTED', ['email' => $email, 'ip' => $ip, 'attempts' => $fails]);

            if ($user) {
                $this->alertSuperAdmins(
                    'Repeated failed sign-ins',
                    "{$fails} failed sign-ins for {$email} within an hour, the last one from {$ip}. The account is not locked. The security log has the details."
                );
            }
        }
    }

    /**
     * Handle logout events.
     */
    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            /** @var User $logoutUser */
            $logoutUser = $event->user;

            $this->recordActivity([
                'user_id' => $logoutUser->id,
                'email' => $logoutUser->email,
                'ip_address' => request()->ip(),
                'user_agent' => substr(request()->userAgent() ?? '', 0, 500),
                'status' => 'logout',
            ]);

            Log::channel('security')->info('LOGOUT', [
                'user_id' => $logoutUser->id,
                'email' => $logoutUser->email,
                'ip' => request()->ip(),
            ]);
        }
    }

    /**
     * Handle lockout events (too many attempts).
     */
    public function onLockout(Lockout $event): void
    {
        $email = $event->request->input('email', 'unknown');
        $ip = $event->request->ip();

        $this->recordActivity([
            'email' => $email,
            'ip_address' => $ip,
            'user_agent' => substr($event->request->userAgent() ?? '', 0, 500),
            'status' => 'locked',
            'failure_reason' => 'rate_limited',
        ]);

        Log::channel('security')->critical('ACCOUNT_LOCKOUT', [
            'email' => $email,
            'ip' => $ip,
            'user_agent' => substr($event->request->userAgent() ?? '', 0, 200),
        ]);
    }

    /**
     * Record an activity to the login_activities table.
     */
    protected function recordActivity(array $data): void
    {
        try {
            if (Schema::hasTable('login_activities')) {
                DB::table('login_activities')->insert(array_merge($data, [
                    'created_at' => now(),
                ]));
            }
        } catch (\Throwable $e) {
            // Silently fail — never break login flow for audit logging
            Log::error('Failed to record login activity: '.$e->getMessage());
        }
    }

    /**
     * Send an alert email to all super admin users.
     * Silently fails — never interrupt the auth flow.
     */
    protected function alertSuperAdmins(string $subject, string $message): void
    {
        try {
            $admins = User::withoutGlobalScopes()->whereNull('deleted_at')->where('user_type', 'super_admin')
                ->where('is_active', true)
                ->pluck('email')
                ->toArray();

            if (empty($admins)) {
                return;
            }

            Mail::to($admins)->queue((new RecordNotificationMail($subject, [$message], null, url('/admin')))
                ->details(['Time' => now()->toDateTimeString()], 'Open admin panel', ''));
        } catch (\Throwable $e) {
            Log::error('Failed to send security alert email: '.$e->getMessage());
        }
    }

    /**
     * Register the listeners.
     */
    public function subscribe($events): array
    {
        return [
            Login::class => 'onLogin',
            Failed::class => 'onFailed',
            Logout::class => 'onLogout',
            Lockout::class => 'onLockout',
        ];
    }
}
