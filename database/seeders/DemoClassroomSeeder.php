<?php

namespace Database\Seeders;

use App\Enums\FeedbackPolicy;
use App\Enums\SessionMode;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Course;
use App\Models\LabSession;
use App\Models\Language;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoClassroomSeeder extends Seeder
{
    public function run(): void
    {
        $lecturer = User::where('role', UserRole::Lecturer)->first();
        $ta = User::where('role', UserRole::Ta)->first();
        $student = User::where('role', UserRole::Student)->first();

        if (! $lecturer) {
            return;
        }

        $course = Course::firstOrCreate(
            ['code' => 'IF101'],
            [
                'name' => 'Algorithms & Programming',
                'description' => 'Foundational C/C++ programming from basic I/O to dynamic programming.',
            ]
        );

        $classroom = Classroom::firstOrCreate(
            [
                'course_id' => $course->id,
                'semester' => '2026/2027-Ganjil',
                'name' => 'IF-A',
            ],
            [
                'lecturer_id' => $lecturer->id,
                'join_code' => 'IF101IFA',
                'is_active' => true,
            ]
        );

        if ($ta) {
            $classroom->members()->syncWithoutDetaching([$ta->id => ['role' => 'ta']]);
        }

        if ($student) {
            $classroom->members()->syncWithoutDetaching([$student->id => ['role' => 'student']]);
        }

        $problems = Problem::query()->orderBy('id')->take(2)->get();

        // 1. Open Lab Practicum (active for 7 days)
        $lab = LabSession::firstOrCreate(
            [
                'classroom_id' => $classroom->id,
                'title' => 'Lab Practicum 1: I/O, Overflow & Subarrays',
            ],
            [
                'description' => 'Practice C/C++ basics, 64-bit integers, and O(N) Kadane algorithm.',
                'mode' => SessionMode::Lab,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addDays(7),
                'grace_seconds' => 60,
                'join_pin' => null,
                'allowed_ip_cidrs' => null,
                'feedback_policy' => FeedbackPolicy::Full,
                'allow_custom_run' => true,
                'submission_cooldown_sec' => 5,
                'max_submissions_per_problem' => null,
                'is_published' => true,
            ]
        );

        // 2. PIN-Protected Midterm Exam (active for 3 hours, PIN: 202601)
        $exam = LabSession::firstOrCreate(
            [
                'classroom_id' => $classroom->id,
                'title' => 'Midterm Practicum Exam (UTS)',
            ],
            [
                'description' => 'Closed-book timed exam. Check in with the lab PIN on the whiteboard.',
                'mode' => SessionMode::Exam,
                'starts_at' => now()->subMinutes(10),
                'ends_at' => now()->addHours(3),
                'grace_seconds' => 30,
                'join_pin' => '202601',
                'allowed_ip_cidrs' => null,
                'feedback_policy' => FeedbackPolicy::SampleOnly,
                'allow_custom_run' => false,
                'submission_cooldown_sec' => 15,
                'max_submissions_per_problem' => 20,
                'is_published' => true,
            ]
        );

        foreach ([$lab, $exam] as $session) {
            foreach ($problems as $idx => $problem) {
                $session->sessionProblems()->firstOrCreate(
                    ['problem_id' => $problem->id],
                    [
                        'label' => chr(65 + $idx),
                        'order_index' => $idx + 1,
                        'max_points' => max(1, $problem->totalPoints() ?: 100),
                    ]
                );
            }
        }

        // Seed 2 additional demo students + sample submissions on Lab 1 Problem B so
        // Lecturers/TAs can immediately demo Plagiarism Workbench & Gradebook Export.
        $siti = User::updateOrCreate(
            ['email' => 'siti@amoj.local'],
            [
                'nim' => '25010102',
                'name' => 'Siti Aminah',
                'role' => UserRole::Student,
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]
        );
        $rizky = User::updateOrCreate(
            ['email' => 'rizky@amoj.local'],
            [
                'nim' => '25010103',
                'name' => 'Rizky Pratama',
                'role' => UserRole::Student,
                'is_active' => true,
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
            ]
        );

        $classroom->members()->syncWithoutDetaching([
            $siti->id => ['role' => 'student'],
            $rizky->id => ['role' => 'student'],
        ]);

        $cpp = Language::where('slug', 'cpp-gpp')->first();
        $kadaneProblem = Problem::where('slug', 'maximum-subarray-sum')->first();

        if ($student && $cpp && $kadaneProblem && $lab->submissions()->where('problem_id', $kadaneProblem->id)->count() === 0) {
            $codeBudi = <<<'CPP'
#include <iostream>
#include <vector>
#include <algorithm>
using namespace std;

int main() {
    ios::sync_with_stdio(false);
    cin.tie(nullptr);
    int n;
    cin >> n;
    vector<long long> arr(n);
    for (int i = 0; i < n; i++) {
        cin >> arr[i];
    }
    long long currentSum = arr[0];
    long long bestSum = arr[0];
    for (int i = 1; i < n; i++) {
        if (currentSum + arr[i] > arr[i]) {
            currentSum = currentSum + arr[i];
        } else {
            currentSum = arr[i];
        }
        if (currentSum > bestSum) {
            bestSum = currentSum;
        }
    }
    cout << bestSum << "\n";
    return 0;
}
CPP;

            // Copied from Budi with renamed variables & comments
            $codeSiti = <<<'CPP'
#include <iostream>
#include <vector>
#include <algorithm>
using namespace std;

// My own solution for subarray sum
int main() {
    ios::sync_with_stdio(false);
    cin.tie(nullptr);
    int count;
    cin >> count;
    vector<long long> nums(count);
    for (int idx = 0; idx < count; idx++) {
        cin >> nums[idx];
    }
    long long running = nums[0];
    long long answer = nums[0];
    for (int idx = 1; idx < count; idx++) {
        if (running + nums[idx] > nums[idx]) {
            running = running + nums[idx];
        } else {
            running = nums[idx];
        }
        if (running > answer) {
            answer = running;
        }
    }
    cout << answer << "\n";
    return 0;
}
CPP;

            // Independent prefix-sum implementation by Rizky
            $codeRizky = <<<'CPP'
#include <cstdio>
#include <climits>

int main() {
    int n;
    if (scanf("%d", &n) != 1) return 0;
    long long prefix = 0;
    long long minPrefix = 0;
    long long result = LLONG_MIN;
    while (n--) {
        long long val;
        scanf("%lld", &val);
        prefix += val;
        long long candidate = prefix - minPrefix;
        if (candidate > result) result = candidate;
        if (prefix < minPrefix) minPrefix = prefix;
    }
    printf("%lld\n", result);
    return 0;
}
CPP;

            foreach ([[$student, $codeBudi, 100], [$siti, $codeSiti, 100], [$rizky, $codeRizky, 100]] as [$u, $src, $score]) {
                $lab->attendances()->firstOrCreate(
                    ['user_id' => $u->id],
                    ['checked_in_at' => now()->subMinutes(45), 'ip_address' => '10.10.1.'.$u->id, 'status' => 'present']
                );
                Submission::create([
                    'lab_session_id' => $lab->id,
                    'problem_id' => $kadaneProblem->id,
                    'user_id' => $u->id,
                    'language_id' => $cpp->id,
                    'source_code' => $src,
                    'source_sha256' => hash('sha256', $src),
                    'status' => 'completed',
                    'verdict' => 'AC',
                    'total_score' => $score,
                    'max_time_ms' => 18,
                    'max_memory_kb' => 3840,
                    'submitted_at' => now()->subMinutes(20),
                    'judged_at' => now()->subMinutes(19),
                ]);
            }
        }
    }
}
