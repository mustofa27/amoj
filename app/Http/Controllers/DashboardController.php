<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Language;
use App\Models\Problem;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $activeLanguages = Language::query()
            ->active()
            ->get(['id', 'slug', 'name', 'judge0_id', 'file_extension', 'compiler_flags']);

        $stats = null;

        if ($request->user()->isStaff()) {
            $stats = [
                'students' => User::query()->where('role', UserRole::Student)->count(),
                'tas' => User::query()->where('role', UserRole::Ta)->count(),
                'lecturers' => User::query()->where('role', UserRole::Lecturer)->count(),
                'active_languages' => $activeLanguages->count(),
                'problems' => Problem::query()->count(),
            ];
        }

        return Inertia::render('Dashboard', [
            'activeLanguages' => $activeLanguages,
            'stats' => $stats,
            'judge0ConfiguredUrl' => config('judge0.driver') === 'local'
                ? 'Local GCC/G++ Dev Runner'
                : config('judge0.base_url'),
        ]);
    }
}
