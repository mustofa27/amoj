<?php

namespace App\Http\Controllers\Staff;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\User;
use App\Services\Sessions\StudentCsvImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ClassroomController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = Classroom::query()
            ->with(['course:id,code,name', 'lecturer:id,name'])
            ->withCount(['students', 'teachingAssistants', 'labSessions']);

        if ($user->isTa()) {
            $query->whereHas('teachingAssistants', fn ($q) => $q->where('users.id', $user->id));
        }

        $classrooms = $query
            ->latest('created_at')
            ->get()
            ->map(fn (Classroom $c) => [
                'id' => $c->id,
                'course_code' => $c->course->code,
                'course_name' => $c->course->name,
                'semester' => $c->semester,
                'name' => $c->name,
                'join_code' => $c->join_code,
                'lecturer_name' => $c->lecturer->name,
                'students_count' => $c->students_count,
                'tas_count' => $c->teaching_assistants_count,
                'sessions_count' => $c->lab_sessions_count,
                'is_active' => $c->is_active,
            ]);

        return Inertia::render('Staff/Classes/Index', [
            'classrooms' => $classrooms,
            'canCreateClass' => $user->isLecturer(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isLecturer(), 403);

        $validated = $request->validate([
            'course_code' => ['required', 'string', 'max:32'],
            'course_name' => ['required', 'string', 'max:160'],
            'semester' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:60'],
        ]);

        $course = Course::firstOrCreate(
            ['code' => strtoupper(trim($validated['course_code']))],
            ['name' => trim($validated['course_name'])]
        );

        $classroom = Classroom::create([
            'course_id' => $course->id,
            'lecturer_id' => $request->user()->id,
            'semester' => trim($validated['semester']),
            'name' => trim($validated['name']),
            'join_code' => strtoupper(Str::random(8)),
            'is_active' => true,
        ]);

        return redirect()
            ->route('staff.classes.show', $classroom)
            ->with('success', "Class {$course->code} — {$classroom->name} created.");
    }

    public function show(Request $request, Classroom $classroom): Response
    {
        abort_unless($classroom->hasStaffAccess($request->user()), 403);

        $classroom->load([
            'course:id,code,name,description',
            'lecturer:id,name,email',
            'students:id,nim,name,email,is_active',
            'teachingAssistants:id,nim,name,email',
            'labSessions' => fn ($q) => $q->withCount(['sessionProblems', 'attendances', 'submissions']),
        ]);

        $availableTas = User::query()
            ->where('role', UserRole::Ta)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'nim', 'name', 'email']);

        return Inertia::render('Staff/Classes/Show', [
            'classroom' => [
                'id' => $classroom->id,
                'course_code' => $classroom->course->code,
                'course_name' => $classroom->course->name,
                'semester' => $classroom->semester,
                'name' => $classroom->name,
                'join_code' => $classroom->join_code,
                'lecturer_name' => $classroom->lecturer->name,
                'students' => $classroom->students->map(fn (User $u) => [
                    'id' => $u->id,
                    'nim' => $u->nim,
                    'name' => $u->name,
                    'email' => $u->email,
                ]),
                'tas' => $classroom->teachingAssistants->map(fn (User $u) => [
                    'id' => $u->id,
                    'nim' => $u->nim,
                    'name' => $u->name,
                    'email' => $u->email,
                ]),
                'sessions' => $classroom->labSessions->map(fn ($s) => [
                    'id' => $s->id,
                    'title' => $s->title,
                    'mode' => $s->mode->value,
                    'mode_label' => $s->mode->label(),
                    'starts_at' => $s->starts_at->toDateTimeString(),
                    'ends_at' => $s->ends_at->toDateTimeString(),
                    'is_active_now' => $s->isActiveNow(),
                    'is_ended' => $s->isEnded(),
                    'requires_pin' => $s->requiresPin(),
                    'problems_count' => $s->session_problems_count,
                    'attendances_count' => $s->attendances_count,
                    'submissions_count' => $s->submissions_count,
                ]),
            ],
            'availableTas' => $availableTas,
            'canManageStaff' => $request->user()->isLecturer(),
        ]);
    }

    public function enrollMember(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($classroom->hasStaffAccess($request->user()), 403);

        $validated = $request->validate([
            'role' => ['required', 'in:student,ta'],
            'identifier' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
            'nim' => ['nullable', 'string', 'max:32'],
        ]);

        if ($validated['role'] === 'ta' && ! $request->user()->isLecturer()) {
            abort(403, 'Only lecturers can assign Teaching Assistants.');
        }

        $identifier = trim($validated['identifier']);

        $user = User::query()
            ->where('email', strtolower($identifier))
            ->orWhere('nim', $identifier)
            ->first();

        if (! $user) {
            if ($validated['role'] === 'ta') {
                return back()->with('error', "No TA account found matching '{$identifier}'.");
            }

            if (! filter_var($identifier, FILTER_VALIDATE_EMAIL) || trim((string) ($validated['name'] ?? '')) === '') {
                return back()->with('error', 'To create a new student account, enter a valid email and student name.');
            }

            $nim = trim((string) ($validated['nim'] ?? '')) ?: null;

            $user = User::create([
                'nim' => $nim,
                'name' => trim((string) $validated['name']),
                'email' => strtolower($identifier),
                'role' => UserRole::Student,
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make($nim ?: 'password'),
            ]);
        }

        $classroom->members()->syncWithoutDetaching([
            $user->id => ['role' => $validated['role']],
        ]);

        return back()->with('success', "Enrolled {$user->name} as {$validated['role']}.");
    }

    public function importStudentsCsv(
        Request $request,
        Classroom $classroom,
        StudentCsvImporter $importer,
    ): RedirectResponse {
        abort_unless($classroom->hasStaffAccess($request->user()), 403);

        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:4096'],
        ]);

        $summary = $importer->import($classroom, $request->file('csv_file')->getRealPath());

        return back()->with(
            'success',
            "Enrolled {$summary['enrolled_count']} student(s) ({$summary['created_users']} new accounts created, {$summary['skipped_rows']} rows skipped)."
        );
    }

    public function removeMember(Request $request, Classroom $classroom, User $user): RedirectResponse
    {
        abort_unless($classroom->hasStaffAccess($request->user()), 403);

        $classroom->members()->detach($user->id);

        return back()->with('success', "Removed {$user->name} from {$classroom->name}.");
    }

    public function regenerateJoinCode(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($request->user()->isLecturer(), 403);

        do {
            $newCode = strtoupper(Str::random(8));
        } while (Classroom::where('join_code', $newCode)->exists());

        $classroom->update(['join_code' => $newCode]);

        return back()->with('success', "Join code rotated to {$newCode}.");
    }
}
