<?php

namespace App\Policies;

use App\Models\Problem;
use App\Models\User;

class ProblemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Problem $problem): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Problem $problem): bool
    {
        return $user->isStaff();
    }

    public function validate(User $user, Problem $problem): bool
    {
        return $user->isStaff();
    }

    public function publish(User $user, Problem $problem): bool
    {
        return $user->isLecturer();
    }

    public function delete(User $user, Problem $problem): bool
    {
        return $user->isLecturer();
    }
}
