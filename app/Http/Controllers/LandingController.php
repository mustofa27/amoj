<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Language;
use App\Models\Problem;
use App\Services\Sso\PolteraSsoClient;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function __invoke(PolteraSsoClient $sso): Response
    {
        return Inertia::render('Landing', [
            'ssoEnabled' => $sso->isConfigured(),
            'allowLocalLogin' => (bool) config('sso.allow_local_login', true),
            'activeLanguages' => Language::query()
                ->active()
                ->pluck('name')
                ->values(),
            'highlights' => [
                'problems' => Problem::query()->count(),
                'classes' => Classroom::query()->where('is_active', true)->count(),
            ],
        ]);
    }
}
