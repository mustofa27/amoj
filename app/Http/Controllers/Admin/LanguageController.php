<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LanguageController extends Controller
{
    public function index(): Response
    {
        $languages = Language::query()
            ->orderBy('sort_order')
            ->get([
                'id',
                'slug',
                'name',
                'judge0_id',
                'monaco_language',
                'file_extension',
                'compiler_flags',
                'is_active',
                'sort_order',
            ]);

        return Inertia::render('Admin/Languages/Index', [
            'languages' => $languages,
        ]);
    }

    public function update(Request $request, Language $language): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'compiler_flags' => ['nullable', 'string', 'max:160'],
        ]);

        $language->update($validated);

        return back()->with('success', "Updated {$language->name}.");
    }
}
