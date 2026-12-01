<?php

namespace App\Services\Sso;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class SsoUserProvisioner
{
    /**
     * Provision or sync a local AMOJ user from the Poltera SSO /oauth/userinfo payload.
     *
     * @param  array<string, mixed>  $profile
     */
    public function provision(array $profile): User
    {
        $sub = isset($profile['sub']) ? trim((string) $profile['sub']) : '';
        $email = isset($profile['email']) ? strtolower(trim((string) $profile['email'])) : '';
        $name = isset($profile['name']) ? trim((string) $profile['name']) : '';

        if ($sub === '' || $email === '') {
            throw new RuntimeException('SSO userinfo response is missing required sub or email.');
        }

        $nrp = isset($profile['nrp']) && trim((string) $profile['nrp']) !== ''
            ? trim((string) $profile['nrp'])
            : null;
        $nip = isset($profile['nip']) && trim((string) $profile['nip']) !== ''
            ? trim((string) $profile['nip'])
            : null;
        $userType = isset($profile['user_type']) ? trim((string) $profile['user_type']) : null;
        $department = isset($profile['department']) && trim((string) $profile['department']) !== ''
            ? trim((string) $profile['department'])
            : ($profile['organization']['department'] ?? null);
        $avatar = isset($profile['avatar']) && trim((string) $profile['avatar']) !== ''
            ? trim((string) $profile['avatar'])
            : null;

        $resolvedRole = $this->resolveRole($profile);

        // 1. Canonical lookup by stable SSO `sub`
        $user = User::query()->where('sso_sub', $sub)->first();

        // 2. Fallback link for pre-created CSV students or lecturers by email or NRP/NIM
        if (! $user) {
            $user = User::query()
                ->where('email', $email)
                ->when($nrp !== null, fn ($q) => $q->orWhere('nim', $nrp))
                ->first();
        }

        if ($user) {
            $updates = [
                'sso_sub' => $sub,
                'name' => $name !== '' ? $name : $user->name,
                'sso_user_type' => $userType,
                'sso_nip' => $nip,
                'sso_department' => $department,
                'sso_avatar' => $avatar,
            ];

            // Sync mutable Microsoft-managed email if it doesn't collide with another local account
            if ($email !== $user->email && ! User::query()->where('email', $email)->where('id', '!=', $user->id)->exists()) {
                $updates['email'] = $email;
            }

            // Sync student NRP -> nim if available and non-colliding
            if ($nrp !== null && $user->nim !== $nrp && ! User::query()->where('nim', $nrp)->where('id', '!=', $user->id)->exists()) {
                $updates['nim'] = $nrp;
            }

            if (config('sso.sync_role_on_login', false)) {
                $updates['role'] = $resolvedRole;
            }

            $user->forceFill($updates)->save();

            return $user->fresh();
        }

        $safeNim = ($nrp !== null && ! User::query()->where('nim', $nrp)->exists()) ? $nrp : null;

        return User::create([
            'sso_sub' => $sub,
            'nim' => $safeNim,
            'name' => $name !== '' ? $name : $email,
            'email' => $email,
            'role' => $resolvedRole,
            'sso_user_type' => $userType,
            'sso_nip' => $nip,
            'sso_department' => $department,
            'sso_avatar' => $avatar,
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => Hash::make(Str::random(40)),
        ]);
    }

    /**
     * Map Poltera SSO roles[] & employee_type into AMOJ's lecturer / ta / student roles.
     *
     * @param  array<string, mixed>  $profile
     */
    public function resolveRole(array $profile): UserRole
    {
        $roleSlugs = [];
        foreach (($profile['roles'] ?? []) as $roleEntry) {
            if (is_array($roleEntry) && isset($roleEntry['slug'])) {
                $roleSlugs[] = strtolower(trim((string) $roleEntry['slug']));
            } elseif (is_string($roleEntry)) {
                $roleSlugs[] = strtolower(trim($roleEntry));
            }
        }

        $lecturerRoles = array_map('strtolower', (array) config('sso.lecturer_roles', ['lecturer', 'dosen', 'admin', 'super-admin']));
        $taRoles = array_map('strtolower', (array) config('sso.ta_roles', ['ta', 'asprak', 'assistant', 'teaching-assistant']));

        foreach ($roleSlugs as $slug) {
            if (in_array($slug, $lecturerRoles, true)) {
                return UserRole::Lecturer;
            }
        }

        if (strtolower((string) ($profile['employee_type'] ?? '')) === 'lecturer') {
            return UserRole::Lecturer;
        }

        foreach ($roleSlugs as $slug) {
            if (in_array($slug, $taRoles, true)) {
                return UserRole::Ta;
            }
        }

        return UserRole::Student;
    }
}
