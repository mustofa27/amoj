<?php

namespace App\Services\Sessions;

use App\Models\LabSession;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Symfony\Component\HttpFoundation\IpUtils;

class SessionAccessGuard
{
    /**
     * @param  array<int, string>|null  $allowedCidrs
     */
    public function ipMatchesCidrs(?string $ip, ?array $allowedCidrs): bool
    {
        if ($allowedCidrs === null || $allowedCidrs === []) {
            return true;
        }

        $clean = array_values(array_filter(array_map('trim', $allowedCidrs)));
        if ($clean === []) {
            return true;
        }

        if (! $ip) {
            return false;
        }

        return IpUtils::checkIp($ip, $clean);
    }

    public function canStudentViewSession(User $user, LabSession $session): bool
    {
        if (! $session->is_published) {
            return false;
        }

        return $session->classroom->hasStudent($user);
    }

    public function hasCheckedIn(User $user, LabSession $session): bool
    {
        return $session->attendances()->where('user_id', $user->id)->exists();
    }

    public function requiresPinCheckIn(User $user, LabSession $session): bool
    {
        if (! $session->requiresPin()) {
            return false;
        }

        return ! $this->hasCheckedIn($user, $session);
    }

    /**
     * Returns null if submission is allowed, or a user-facing error message if blocked.
     */
    public function validateCanSubmit(User $user, LabSession $session, Problem $problem, ?string $ip): ?string
    {
        if (! $this->canStudentViewSession($user, $session)) {
            return 'You are not enrolled in this class or the session is unpublished.';
        }

        if ($session->isUpcoming()) {
            return 'This session has not started yet.';
        }

        if (! $session->isAcceptingSubmissions()) {
            return 'The submission window for this session has closed.';
        }

        if (! $this->ipMatchesCidrs($ip, $session->allowed_ip_cidrs)) {
            return 'Access denied: your network IP is outside the allowed campus lab range.';
        }

        if ($this->requiresPinCheckIn($user, $session)) {
            return 'You must check in with the session PIN before submitting.';
        }

        if (! $session->sessionProblems()->where('problem_id', $problem->id)->exists()) {
            return 'This problem is not part of the active session.';
        }

        if ($session->max_submissions_per_problem !== null) {
            $count = Submission::query()
                ->where('lab_session_id', $session->id)
                ->where('problem_id', $problem->id)
                ->where('user_id', $user->id)
                ->count();

            if ($count >= $session->max_submissions_per_problem) {
                return "Maximum submission limit ({$session->max_submissions_per_problem}) reached for this problem.";
            }
        }

        if ($session->submission_cooldown_sec > 0) {
            $lastSubmitted = Submission::query()
                ->where('lab_session_id', $session->id)
                ->where('user_id', $user->id)
                ->latest('submitted_at')
                ->value('submitted_at');

            if ($lastSubmitted) {
                $elapsed = now()->diffInSeconds($lastSubmitted, true);
                if ($elapsed < $session->submission_cooldown_sec) {
                    $wait = (int) ceil($session->submission_cooldown_sec - $elapsed);

                    return "Please wait {$wait} second(s) before submitting again.";
                }
            }
        }

        return null;
    }
}
