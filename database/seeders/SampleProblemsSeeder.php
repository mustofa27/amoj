<?php

namespace Database\Seeders;

use App\Enums\ProblemDifficulty;
use App\Enums\UserRole;
use App\Enums\ValidationStatus;
use App\Models\Language;
use App\Models\Problem;
use App\Models\User;
use App\Services\Problems\TestCaseStorage;
use Illuminate\Database\Seeder;

class SampleProblemsSeeder extends Seeder
{
    public function run(TestCaseStorage $storage): void
    {
        $lecturer = User::query()->where('role', UserRole::Lecturer)->first();
        $cpp = Language::query()->where('slug', 'cpp-gpp')->first();

        if (! $lecturer || ! $cpp) {
            return;
        }

        // Problem 1: Basic — A + B (teaches 64-bit integer overflow via subtasks)
        if (! Problem::where('slug', 'a-plus-b-basics')->exists()) {
            $p1 = Problem::create([
                'author_id' => $lecturer->id,
                'slug' => 'a-plus-b-basics',
                'title' => 'Sum of Two Integers',
                'statement_md' => "Given two integers \$A\$ and \$B\$, output their sum \$A + B\$.\n\nPay attention to integer overflow on **Subtask 2**: standard 32-bit `int` cannot hold values up to \$2 \\times 10^{18}\$.",
                'input_format_md' => 'A single line containing two space-separated integers $A$ and $B$.',
                'output_format_md' => 'Output a single integer: the value of $A + B$.',
                'constraints_md' => "- **Subtask 1 (40 points):** \$-10^9 \\le A, B \\le 10^9\$\n- **Subtask 2 (60 points):** \$-10^{18} \\le A, B \\le 10^{18}\$",
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Basic I/O', 'Data Types', 'Overflow'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'starter_code' => "#include <iostream>\nusing namespace std;\n\nint main() {\n    long long a, b;\n    if (cin >> a >> b) {\n        // TODO: print a + b\n    }\n    return 0;\n}\n",
                'reference_language_id' => $cpp->id,
                'reference_code' => "#include <iostream>\nusing namespace std;\n\nint main() {\n    ios::sync_with_stdio(false);\n    cin.tie(nullptr);\n    long long a, b;\n    if (cin >> a >> b) {\n        cout << (a + b) << '\\n';\n    }\n    return 0;\n}\n",
                'validation_status' => ValidationStatus::Unverified,
                'is_published' => false,
            ]);

            $sSample = $p1->subtasks()->create(['order_index' => 1, 'name' => 'Sample Cases', 'points' => 0, 'is_sample' => true]);
            $s1 = $p1->subtasks()->create(['order_index' => 2, 'name' => 'Subtask 1: 32-bit Range', 'points' => 40, 'is_sample' => false]);
            $s2 = $p1->subtasks()->create(['order_index' => 3, 'name' => 'Subtask 2: 64-bit Range', 'points' => 60, 'is_sample' => false]);

            $storage->storeCase($sSample, 'sample_01', "19 23\n", "42\n", 1);
            $storage->storeCase($sSample, 'sample_02', "-5 12\n", "7\n", 2);
            $storage->storeCase($s1, 'small_01', "100000 250000\n", "350000\n", 1);
            $storage->storeCase($s1, 'small_02', "-999999999 999999999\n", "0\n", 2);
            $storage->storeCase($s2, 'large_01', "1000000000000000000 1000000000000000000\n", "2000000000000000000\n", 1);
            $storage->storeCase($s2, 'large_02', "-900000000000000000 123456789012345678\n", "-776543210987654322\n", 2);
        }

        // Problem 2: Intermediate — Maximum Subarray Sum (teaches O(N^2) vs O(N) Kadane via subtasks)
        if (! Problem::where('slug', 'maximum-subarray-sum')->exists()) {
            $p2 = Problem::create([
                'author_id' => $lecturer->id,
                'slug' => 'maximum-subarray-sum',
                'title' => 'Maximum Contiguous Subarray Sum',
                'statement_md' => "Given an array of \$N\$ integers \$a_1, a_2, \\dots, a_N\$, find the maximum possible sum of a **non-empty** contiguous subarray:\n\n\$\$\\max_{1 \\le l \\le r \\le N} \\sum_{i=l}^{r} a_i\$\$",
                'input_format_md' => "The first line contains a single integer \$N\$.\n\nThe second line contains \$N\$ space-separated integers \$a_1, a_2, \\dots, a_N\$.",
                'output_format_md' => 'Output a single integer denoting the maximum contiguous subarray sum.',
                'constraints_md' => "- **Subtask 1 (40 points):** \$1 \\le N \\le 1\\,000\$, \$|a_i| \\le 10^9\$ (\$O(N^2)\$ passes)\n- **Subtask 2 (60 points):** \$1 \\le N \\le 2 \\times 10^5\$, \$|a_i| \\le 10^9\$ (\$O(N)\$ required)",
                'difficulty' => ProblemDifficulty::Intermediate,
                'topic_tags' => ['Arrays', 'Dynamic Programming', 'Kadane'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'starter_code' => "#include <iostream>\n#include <vector>\nusing namespace std;\n\nint main() {\n    ios::sync_with_stdio(false);\n    cin.tie(nullptr);\n\n    int n;\n    cin >> n;\n    vector<long long> a(n);\n    for (int i = 0; i < n; ++i) cin >> a[i];\n\n    // TODO: compute maximum subarray sum\n    return 0;\n}\n",
                'reference_language_id' => $cpp->id,
                'reference_code' => "#include <algorithm>\n#include <iostream>\nusing namespace std;\n\nint main() {\n    ios::sync_with_stdio(false);\n    cin.tie(nullptr);\n\n    int n;\n    if (!(cin >> n)) return 0;\n    long long x;\n    cin >> x;\n    long long cur = x, best = x;\n    for (int i = 1; i < n; ++i) {\n        cin >> x;\n        cur = max(x, cur + x);\n        best = max(best, cur);\n    }\n    cout << best << '\\n';\n    return 0;\n}\n",
                'validation_status' => ValidationStatus::Unverified,
                'is_published' => false,
            ]);

            $sSample = $p2->subtasks()->create(['order_index' => 1, 'name' => 'Sample Cases', 'points' => 0, 'is_sample' => true]);
            $s1 = $p2->subtasks()->create(['order_index' => 2, 'name' => 'Subtask 1: N <= 1,000', 'points' => 40, 'is_sample' => false]);
            $s2 = $p2->subtasks()->create(['order_index' => 3, 'name' => 'Subtask 2: N <= 200,000', 'points' => 60, 'is_sample' => false]);

            $storage->storeCase($sSample, 'sample_01', "8\n-1 3 -2 5 3 -5 2 2\n", "9\n", 1);
            $storage->storeCase($sSample, 'sample_02', "3\n-5 -2 -9\n", "-2\n", 2);
            $storage->storeCase($s1, 'sub1_01', "5\n4 -1 2 1 -5\n", "6\n", 1);
            $storage->storeCase($s1, 'sub1_02', "1\n1000000000\n", "1000000000\n", 2);
            $storage->storeCase($s2, 'sub2_01', "6\n1000000000 1000000000 -1 1000000000 1000000000 -5\n", "3999999999\n", 1);
            $storage->storeCase($s2, 'sub2_02', "4\n-1000000000 -1000000000 -1000000000 -1\n", "-1\n", 2);
        }
    }
}
