<?php

use App\Http\Controllers\Admin\LanguageController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\PlaygroundController;
use App\Http\Controllers\Staff\AiDetectionController;
use App\Http\Controllers\Staff\ClassroomController;
use App\Http\Controllers\Staff\LabSessionController;
use App\Http\Controllers\Staff\PlagiarismController;
use App\Http\Controllers\Staff\ProblemController;
use App\Http\Controllers\Staff\ProblemTryController;
use App\Http\Controllers\Staff\SubtaskController;
use App\Http\Controllers\Staff\TestCaseController;
use App\Http\Controllers\Student\StudentIdeController;
use App\Http\Controllers\Student\StudentSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:amoj-login')->name('login.store');
    Route::get('/auth/sso/redirect', [SsoAuthController::class, 'redirect'])->name('sso.redirect');
    Route::get('/auth/sso/callback', [SsoAuthController::class, 'callback'])->name('sso.callback');
});

// Inbound Backchannel Single Logout webhook from Poltera SSO (HMAC-SHA256 verified, CSRF-exempt)
Route::post('/auth/sso/logout', [SsoAuthController::class, 'backchannelLogout'])->name('sso.backchannel.logout');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    // Standalone Code Editor & Compiler (accessible outside any problem or session)
    Route::get('/playground', [PlaygroundController::class, 'index'])->name('playground.index');
    Route::post('/playground/run', [PlaygroundController::class, 'run'])
        ->middleware('throttle:amoj-custom-run')
        ->name('playground.run');

    // Student Lab & Exam Workspace
    Route::middleware('role:student')->prefix('student')->name('student.')->group(function () {
        Route::get('/sessions', [StudentSessionController::class, 'index'])->name('sessions.index');
        Route::post('/classes/join', [StudentSessionController::class, 'joinClass'])->middleware('throttle:15,1')->name('classes.join');
        Route::get('/sessions/{session}/checkin', [StudentSessionController::class, 'showCheckIn'])->name('sessions.checkin');
        Route::post('/sessions/{session}/checkin', [StudentSessionController::class, 'storeCheckIn'])->name('sessions.checkin.store');
        Route::get('/sessions/{session}', [StudentSessionController::class, 'show'])->name('sessions.show');

        Route::get('/sessions/{session}/problems/{problem}', [StudentIdeController::class, 'solve'])->name('ide.solve');
        Route::post('/sessions/{session}/problems/{problem}/run', [StudentIdeController::class, 'runCustomInput'])->middleware('throttle:amoj-custom-run')->name('ide.run');
        Route::post('/sessions/{session}/problems/{problem}/submit', [StudentIdeController::class, 'submit'])->middleware('throttle:amoj-submit')->name('ide.submit');
        Route::get('/sessions/{session}/problems/{problem}/submissions', [StudentIdeController::class, 'pollSubmissions'])->name('ide.submissions');
    });

    // Staff (Lecturer & TA)
    Route::middleware('role:lecturer,ta')->prefix('staff')->name('staff.')->group(function () {
        Route::resource('problems', ProblemController::class);
        Route::get('/problems/{problem}/try', [ProblemTryController::class, 'show'])
            ->name('problems.try');
        Route::post('/problems/{problem}/try/run', [ProblemTryController::class, 'run'])
            ->middleware('throttle:amoj-custom-run')
            ->name('problems.try.run');
        Route::post('/problems/{problem}/try/submit', [ProblemTryController::class, 'submit'])
            ->middleware('throttle:amoj-submit')
            ->name('problems.try.submit');
        Route::post('/problems/{problem}/validate', [ProblemController::class, 'validateReference'])
            ->name('problems.validate');
        Route::patch('/problems/{problem}/publish', [ProblemController::class, 'togglePublish'])
            ->name('problems.publish');

        Route::post('/problems/{problem}/subtasks', [SubtaskController::class, 'store'])
            ->name('problems.subtasks.store');
        Route::patch('/problems/{problem}/subtasks/{subtask}', [SubtaskController::class, 'update'])
            ->name('problems.subtasks.update');
        Route::delete('/problems/{problem}/subtasks/{subtask}', [SubtaskController::class, 'destroy'])
            ->name('problems.subtasks.destroy');

        Route::post('/problems/{problem}/subtasks/{subtask}/test-cases', [TestCaseController::class, 'store'])
            ->name('problems.subtasks.test-cases.store');
        Route::post('/problems/{problem}/subtasks/{subtask}/test-cases/zip', [TestCaseController::class, 'importZip'])
            ->name('problems.subtasks.test-cases.zip');
        Route::delete('/problems/{problem}/subtasks/{subtask}/test-cases/{testCase}', [TestCaseController::class, 'destroy'])
            ->name('problems.subtasks.test-cases.destroy');

        // Classes & Lab/Exam Sessions
        Route::get('/classes', [ClassroomController::class, 'index'])->name('classes.index');
        Route::post('/classes', [ClassroomController::class, 'store'])->name('classes.store');
        Route::get('/classes/{classroom}', [ClassroomController::class, 'show'])->name('classes.show');
        Route::post('/classes/{classroom}/members', [ClassroomController::class, 'enrollMember'])->name('classes.members.store');
        Route::post('/classes/{classroom}/students/csv', [ClassroomController::class, 'importStudentsCsv'])->name('classes.students.csv');
        Route::post('/classes/{classroom}/join-code/regenerate', [ClassroomController::class, 'regenerateJoinCode'])->name('classes.join-code.regenerate');
        Route::delete('/classes/{classroom}/members/{user}', [ClassroomController::class, 'removeMember'])->name('classes.members.destroy');

        Route::get('/classes/{classroom}/sessions/create', [LabSessionController::class, 'create'])->name('sessions.create');
        Route::post('/classes/{classroom}/sessions', [LabSessionController::class, 'store'])->name('sessions.store');
        Route::get('/sessions/{session}', [LabSessionController::class, 'show'])->name('sessions.show');
        Route::get('/sessions/{session}/edit', [LabSessionController::class, 'edit'])->name('sessions.edit');
        Route::put('/sessions/{session}', [LabSessionController::class, 'update'])->name('sessions.update');
        Route::patch('/sessions/{session}/custom-run', [LabSessionController::class, 'toggleCustomRun'])->name('sessions.custom-run.toggle');
        Route::delete('/sessions/{session}', [LabSessionController::class, 'destroy'])->name('sessions.destroy');
        Route::get('/sessions/{session}/gradebook.csv', [LabSessionController::class, 'exportGradebook'])->name('sessions.gradebook.csv');
        Route::post('/sessions/{session}/problems', [LabSessionController::class, 'attachProblem'])->name('sessions.problems.attach');
        Route::delete('/sessions/{session}/problems/{problem}', [LabSessionController::class, 'detachProblem'])->name('sessions.problems.detach');
        Route::post('/sessions/{session}/submissions/{submission}/rejudge', [LabSessionController::class, 'rejudgeSubmission'])->name('sessions.submissions.rejudge');

        // Plagiarism Workbench & Side-by-Side Diff
        Route::get('/sessions/{session}/plagiarism', [PlagiarismController::class, 'index'])->name('sessions.plagiarism.index');
        Route::post('/sessions/{session}/plagiarism/run', [PlagiarismController::class, 'run'])->name('sessions.plagiarism.run');
        Route::get('/sessions/{session}/plagiarism/pairs/{pair}', [PlagiarismController::class, 'compare'])->name('sessions.plagiarism.compare');
        Route::patch('/sessions/{session}/plagiarism/pairs/{pair}', [PlagiarismController::class, 'review'])->name('sessions.plagiarism.review');

        // AI Use Review
        Route::get('/sessions/{session}/ai-detection', [AiDetectionController::class, 'index'])->name('sessions.ai-detection.index');
        Route::post('/sessions/{session}/ai-detection/scan', [AiDetectionController::class, 'scan'])->name('sessions.ai-detection.scan');
        Route::get('/sessions/{session}/ai-detection/{report}', [AiDetectionController::class, 'show'])->name('sessions.ai-detection.show');
        Route::patch('/sessions/{session}/ai-detection/{report}', [AiDetectionController::class, 'review'])->name('sessions.ai-detection.review');
    });

    // Lecturer-only Admin
    Route::middleware('role:lecturer')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
        Route::patch('/languages/{language}', [LanguageController::class, 'update'])->name('languages.update');
    });
});
