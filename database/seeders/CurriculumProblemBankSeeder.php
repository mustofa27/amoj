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

class CurriculumProblemBankSeeder extends Seeder
{
    public function run(TestCaseStorage $storage): void
    {
        $author = User::query()
            ->where('role', UserRole::Lecturer)
            ->orderBy('id')
            ->first()
            ?? User::query()->orderBy('id')->first();

        $cLang = Language::query()->where('slug', 'c-gcc')->first();

        if (! $author || ! $cLang) {
            $this->command?->error('Ensure at least one Lecturer user and LanguageSeeder exist before running CurriculumProblemBankSeeder.');

            return;
        }

        $definitions = $this->problemDefinitions();

        foreach ($definitions as $def) {
            if (Problem::where('slug', $def['slug'])->exists()) {
                $this->command?->line("  Skipping existing problem: {$def['slug']}");

                continue;
            }

            $problem = Problem::create([
                'author_id' => $author->id,
                'slug' => $def['slug'],
                'title' => $def['title'],
                'statement_md' => $def['statement_md'],
                'input_format_md' => $def['input_format_md'],
                'output_format_md' => $def['output_format_md'],
                'constraints_md' => $def['constraints_md'],
                'difficulty' => $def['difficulty'],
                'topic_tags' => $def['topic_tags'],
                'time_limit_ms' => $def['time_limit_ms'],
                'memory_limit_kb' => $def['memory_limit_kb'],
                'starter_code' => $def['starter_code'],
                'reference_language_id' => $cLang->id,
                'reference_code' => $def['reference_code'],
                'validation_status' => ValidationStatus::Unverified,
                'is_published' => false,
            ]);

            foreach ($def['subtasks'] as $subIdx => $subDef) {
                $subtask = $problem->subtasks()->create([
                    'order_index' => $subIdx + 1,
                    'name' => $subDef['name'],
                    'points' => $subDef['points'],
                    'is_sample' => $subDef['is_sample'],
                ]);

                foreach ($subDef['cases'] as $caseIdx => [$name, $input, $expected]) {
                    $storage->storeCase($subtask, $name, $input, $expected, $caseIdx + 1);
                }
            }

            $this->command?->info("  Created problem: {$problem->title} ({$problem->slug})");
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function problemDefinitions(): array
    {
        return [
            // =================================================================
            // 1. Input/Output — Welcome Name
            // =================================================================
            [
                'slug' => 'io-welcome-name',
                'title' => 'Welcome Greeting',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Input/Output', 'Strings'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Write a program that reads a user's name from standard input and outputs a welcome message in the format:\n\n`Welcome <name>`",
                'input_format_md' => 'A single line containing a non-empty string $S$ representing the name (may contain spaces in Subtask 2).',
                'output_format_md' => 'Output a single line: `Welcome ` followed by the exact input name.',
                'constraints_md' => "- **Subtask 1 (50 points):** Single-word name with no spaces ($1 \\le |S| \\le 50$)\n- **Subtask 2 (50 points):** Full name that may contain spaces ($1 \\le |S| \\le 100$, use `fgets`)",
                'starter_code' => "#include <stdio.h>\n#include <string.h>\n\nint main(void) {\n    char name[256];\n    /* TODO: read name and print Welcome <name> */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <string.h>\n\nint main(void) {\n    char name[512];\n    if (fgets(name, sizeof(name), stdin) != NULL) {\n        name[strcspn(name, \"\\r\\n\")] = '\\0';\n        printf(\"Welcome %s\\n\", name);\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "Ahmad\n", "Welcome Ahmad\n"],
                            ['sample_02', "Budi Santoso\n", "Welcome Budi Santoso\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Single-Word Names',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['word_01', "Siti\n", "Welcome Siti\n"],
                            ['word_02', "Poltera\n", "Welcome Poltera\n"],
                            ['word_03', "A\n", "Welcome A\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Multi-Word Full Names',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['full_01', "Rina Dewi Pratama\n", "Welcome Rina Dewi Pratama\n"],
                            ['full_02', "Dr. Ahmad Mustofa\n", "Welcome Dr. Ahmad Mustofa\n"],
                            ['full_03', "Informatics Engineering 2026\n", "Welcome Informatics Engineering 2026\n"],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 2. Input/Output — Number Times 2
            // =================================================================
            [
                'slug' => 'io-double-number',
                'title' => 'Double the Number',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Input/Output', 'Arithmetic', 'Data Types'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => 'Given a single integer $N$, compute and output the value of $2 \times N$.',
                'input_format_md' => 'A single line containing one integer $N$.',
                'output_format_md' => 'Output a single integer equal to $2N$.',
                'constraints_md' => "- **Subtask 1 (50 points):** \$-10^9 \\le N \\le 10^9\$\n- **Subtask 2 (50 points):** \$-4 \\times 10^{18} \\le N \\le 4 \\times 10^{18}\$ (requires 64-bit `long long`)",
                'starter_code' => "#include <stdio.h>\n\nint main(void) {\n    long long n;\n    /* TODO: read n and output n * 2 */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n\nint main(void) {\n    long long n;\n    if (scanf(\"%lld\", &n) == 1) {\n        printf(\"%lld\\n\", n * 2LL);\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "21\n", "42\n"],
                            ['sample_02', "-7\n", "-14\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: 32-bit Safe Range',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['small_01', "0\n", "0\n"],
                            ['small_02', "1000000000\n", "2000000000\n"],
                            ['small_03', "-999999999\n", "-1999999998\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: 64-bit Integers',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['large_01', "3000000000\n", "6000000000\n"],
                            ['large_02', "2500000000000000000\n", "5000000000000000000\n"],
                            ['large_03', "-1234567890123456789\n", "-2469135780246913578\n"],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 3. Branching — Even or Odd
            // =================================================================
            [
                'slug' => 'branching-even-or-odd',
                'title' => 'Even or Odd Checker',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Branching', 'Modulo'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Given an integer \$N\$, determine whether \$N\$ is **even** or **odd**.\n\nPrint `EVEN` if \$N\$ is divisible by 2, or `ODD` otherwise.",
                'input_format_md' => 'A single integer $N$.',
                'output_format_md' => 'Output `EVEN` if $N$ is even, or `ODD` if $N$ is odd (exact uppercase).',
                'constraints_md' => "- **Subtask 1 (50 points):** \$0 \\le N \\le 10^6\$\n- **Subtask 2 (50 points):** \$-10^{18} \\le N \\le 10^{18}\$ (watch out for negative odd numbers where `N % 2 == -1` in C/C++!)",
                'starter_code' => "#include <stdio.h>\n\nint main(void) {\n    long long n;\n    if (scanf(\"%lld\", &n) != 1) return 0;\n    /* TODO: print EVEN or ODD */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n\nint main(void) {\n    long long n;\n    if (scanf(\"%lld\", &n) == 1) {\n        puts(n % 2 == 0 ? \"EVEN\" : \"ODD\");\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "10\n", "EVEN\n"],
                            ['sample_02', "7\n", "ODD\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Non-Negative Integers',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['pos_01', "0\n", "EVEN\n"],
                            ['pos_02', "1\n", "ODD\n"],
                            ['pos_03', "999998\n", "EVEN\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Negative & 64-bit Integers',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['neg_01', "-3\n", "ODD\n"],
                            ['neg_02', "-42\n", "EVEN\n"],
                            ['neg_03', "-999999999999999999\n", "ODD\n"],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 4. Branching — Factor Check (A divides B)
            // =================================================================
            [
                'slug' => 'branching-factor-check',
                'title' => 'Factor Checker',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Branching', 'Divisibility', 'Edge Cases'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Given two integers \$A\$ and \$B\$, determine whether the **first number** \$A\$ is a factor (divisor) of the **second number** \$B\$.\n\nAn integer \$A \\neq 0\$ is a factor of \$B\$ if \$B \\bmod A = 0\$. Note that **0 is never a factor** of any integer (avoid division by zero!).",
                'input_format_md' => 'A single line containing two space-separated integers $A$ and $B$.',
                'output_format_md' => 'Output `YES` if $A$ is a factor of $B$, otherwise output `NO`.',
                'constraints_md' => "- **Subtask 1 (60 points):** \$1 \\le A, B \\le 10^9\$\n- **Subtask 2 (40 points):** \$-10^{18} \\le A, B \\le 10^{18}\$, including edge cases with \$A = 0\$ and \$B = 0\$",
                'starter_code' => "#include <stdio.h>\n\nint main(void) {\n    long long a, b;\n    if (scanf(\"%lld %lld\", &a, &b) != 2) return 0;\n    /* TODO: check if a is a factor of b (guard against a == 0!) */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n\nint main(void) {\n    long long a, b;\n    if (scanf(\"%lld %lld\", &a, &b) == 2) {\n        if (a != 0 && b % a == 0) {\n            puts(\"YES\");\n        } else {\n            puts(\"NO\");\n        }\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "3 12\n", "YES\n"],
                            ['sample_02', "5 12\n", "NO\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Positive Integers',
                        'points' => 60,
                        'is_sample' => false,
                        'cases' => [
                            ['pos_01', "1 999999999\n", "YES\n"],
                            ['pos_02', "12 3\n", "NO\n"],
                            ['pos_03', "25 625\n", "YES\n"],
                            ['pos_04', "13 100\n", "NO\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Zero & Negative Edge Cases',
                        'points' => 40,
                        'is_sample' => false,
                        'cases' => [
                            ['edge_01', "0 10\n", "NO\n"],
                            ['edge_02', "0 0\n", "NO\n"],
                            ['edge_03', "7 0\n", "YES\n"],
                            ['edge_04', "-6 42\n", "YES\n"],
                            ['edge_05', "-5 -23\n", "NO\n"],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 5. Looping — Star Square Pattern
            // =================================================================
            [
                'slug' => 'looping-star-square',
                'title' => 'Star Square Pattern',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Looping', 'Nested Loops', 'Patterns'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Given a positive integer \$N\$, print a solid square pattern of size \$N \\times N\$ using the `*` character.\n\nEach of the \$N\$ lines must contain exactly \$N\$ consecutive `*` characters with no spaces.",
                'input_format_md' => 'A single positive integer $N$.',
                'output_format_md' => 'Output $N$ lines, each containing $N$ `*` characters.',
                'constraints_md' => "- **Subtask 1 (50 points):** \$1 \\le N \\le 5\$\n- **Subtask 2 (50 points):** \$1 \\le N \\le 50\$",
                'starter_code' => "#include <stdio.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1) return 0;\n    /* TODO: print an n x n square of '*' */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) == 1) {\n        for (int i = 0; i < n; ++i) {\n            for (int j = 0; j < n; ++j) {\n                putchar('*');\n            }\n            putchar('\\n');\n        }\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "3\n", "***\n***\n***\n"],
                            ['sample_02', "1\n", "*\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Squares (N <= 5)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['sq_2', "2\n", "**\n**\n"],
                            ['sq_4', "4\n", "****\n****\n****\n****\n"],
                            ['sq_5', "5\n", "*****\n*****\n*****\n*****\n*****\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Larger Squares (N <= 50)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['sq_8', "8\n", str_repeat(str_repeat('*', 8)."\n", 8)],
                            ['sq_15', "15\n", str_repeat(str_repeat('*', 15)."\n", 15)],
                            ['sq_50', "50\n", str_repeat(str_repeat('*', 50)."\n", 50)],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 6. Looping — Star Triangle Pattern
            // =================================================================
            [
                'slug' => 'looping-star-triangle',
                'title' => 'Star Triangle Pattern',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Looping', 'Nested Loops', 'Patterns'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Given a positive integer \$N\$, print a left-aligned right triangle of `*` characters with height \$N\$ and base \$N\$.\n\nRow \$i\$ (for \$1 \\le i \\le N\$) must contain exactly \$i\$ consecutive `*` characters.",
                'input_format_md' => 'A single positive integer $N$.',
                'output_format_md' => 'Output $N$ lines where the $i$-th line contains $i$ `*` characters.',
                'constraints_md' => "- **Subtask 1 (50 points):** \$1 \\le N \\le 5\$\n- **Subtask 2 (50 points):** \$1 \\le N \\le 50\$",
                'starter_code' => "#include <stdio.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1) return 0;\n    /* TODO: print triangle of height and base n */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) == 1) {\n        for (int i = 1; i <= n; ++i) {\n            for (int j = 0; j < i; ++j) {\n                putchar('*');\n            }\n            putchar('\\n');\n        }\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "4\n", "*\n**\n***\n****\n"],
                            ['sample_02', "1\n", "*\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Triangles (N <= 5)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['tri_2', "2\n", "*\n**\n"],
                            ['tri_3', "3\n", "*\n**\n***\n"],
                            ['tri_5', "5\n", "*\n**\n***\n****\n*****\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Larger Triangles (N <= 50)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['tri_10', "10\n", $this->trianglePattern(10)],
                            ['tri_25', "25\n", $this->trianglePattern(25)],
                            ['tri_50', "50\n", $this->trianglePattern(50)],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 7. Array — Vector Dot Product
            // =================================================================
            [
                'slug' => 'array-vector-dot-product',
                'title' => 'Vector Dot Product',
                'difficulty' => ProblemDifficulty::Intermediate,
                'topic_tags' => ['Arrays', 'Vectors', 'Math'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Given two integer vectors \$\\mathbf{A} = (a_1, a_2, \\dots, a_N)\$ and \$\\mathbf{B} = (b_1, b_2, \\dots, b_N)\$ of equal dimension \$N\$, compute their **dot product**:\n\n\$\$\\mathbf{A} \\cdot \\mathbf{B} = \\sum_{i=1}^{N} a_i \\cdot b_i\$\$",
                'input_format_md' => "- Line 1: an integer \$N\$ (the length of both vectors)\n- Line 2: \$N\$ space-separated integers \$a_1, a_2, \\dots, a_N\$\n- Line 3: \$N\$ space-separated integers \$b_1, b_2, \\dots, b_N\$",
                'output_format_md' => 'Output a single integer: the dot product of $\mathbf{A}$ and $\mathbf{B}$.',
                'constraints_md' => "- **Subtask 1 (50 points):** \$1 \\le N \\le 100\$, \$|a_i|, |b_i| \\le 1\\,000\$\n- **Subtask 2 (50 points):** \$1 \\le N \\le 10^5\$, \$|a_i|, |b_i| \\le 10^6\$ (use 64-bit `long long`)",
                'starter_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1 || n <= 0) return 0;\n\n    long long *a = malloc((size_t)n * sizeof(long long));\n    long long *b = malloc((size_t)n * sizeof(long long));\n    if (a == NULL || b == NULL) {\n        free(a);\n        free(b);\n        return 1;\n    }\n    for (int i = 0; i < n; ++i) scanf(\"%lld\", &a[i]);\n    for (int i = 0; i < n; ++i) scanf(\"%lld\", &b[i]);\n\n    /* TODO: compute and print dot product */\n    free(a);\n    free(b);\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1 || n <= 0) return 0;\n\n    long long *a = malloc((size_t)n * sizeof(long long));\n    long long *b = malloc((size_t)n * sizeof(long long));\n    if (a == NULL || b == NULL) {\n        free(a);\n        free(b);\n        return 1;\n    }\n\n    for (int i = 0; i < n; ++i) {\n        if (scanf(\"%lld\", &a[i]) != 1) {\n            free(a);\n            free(b);\n            return 0;\n        }\n    }\n    for (int i = 0; i < n; ++i) {\n        if (scanf(\"%lld\", &b[i]) != 1) {\n            free(a);\n            free(b);\n            return 0;\n        }\n    }\n\n    long long dot = 0;\n    for (int i = 0; i < n; ++i) {\n        dot += a[i] * b[i];\n    }\n    printf(\"%lld\\n\", dot);\n\n    free(a);\n    free(b);\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "3\n1 3 -5\n4 -2 -1\n", "3\n"],
                            ['sample_02', "2\n2 4\n3 5\n", "26\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Vectors',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['vec_01', "1\n-7\n8\n", "-56\n"],
                            ['vec_02', "4\n1 0 -1 2\n5 9 3 -4\n", "-6\n"],
                            ['vec_03', "5\n10 20 30 40 50\n1 1 1 1 1\n", "150\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Large 64-bit Vectors',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            ['vec_big_01', "3\n1000000 1000000 1000000\n1000000 1000000 1000000\n", "3000000000000\n"],
                            ['vec_big_02', "4\n-1000000 500000 -250000 1000000\n1000000 -500000 400000 -1000000\n", "-2350000000000\n"],
                            ['vec_big_03', "5\n999999 -999999 999999 -999999 0\n999999 999999 999999 999999 1000000\n", "0\n"],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 8. Array — Matrix Multiplication
            // =================================================================
            [
                'slug' => 'array-matrix-multiplication',
                'title' => 'Matrix Multiplication',
                'difficulty' => ProblemDifficulty::Intermediate,
                'topic_tags' => ['Arrays', '2D Arrays', 'Matrices'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Given a matrix \$A\$ of size \$R \\times K\$ and a matrix \$B\$ of size \$K \\times C\$, compute their matrix product \$M = A \\times B\$ of size \$R \\times C\$, where:\n\n\$\$M_{i,j} = \\sum_{t=1}^{K} A_{i,t} \\cdot B_{t,j}\$\$",
                'input_format_md' => "- Line 1: three space-separated integers \$R\$, \$K\$, and \$C\$\n- Next \$R\$ lines: \$K\$ space-separated integers per line representing matrix \$A\$\n- Next \$K\$ lines: \$C\$ space-separated integers per line representing matrix \$B\$",
                'output_format_md' => 'Output $R$ lines, each containing $C$ space-separated integers representing the product matrix $M = A \times B$.',
                'constraints_md' => "- **Subtask 1 (50 points):** \$1 \\le R, K, C \\le 10\$, \$|A_{i,t}|, |B_{t,j}| \\le 100\$\n- **Subtask 2 (50 points):** \$1 \\le R, K, C \\le 100\$, \$|A_{i,t}|, |B_{t,j}| \\le 10^4\$ (use `long long`)",
                'starter_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int r, k, c;\n    if (scanf(\"%d %d %d\", &r, &k, &c) != 3) return 0;\n\n    long long *a = malloc((size_t)r * (size_t)k * sizeof(long long));\n    long long *b = malloc((size_t)k * (size_t)c * sizeof(long long));\n    if (a == NULL || b == NULL) {\n        free(a);\n        free(b);\n        return 1;\n    }\n    for (int i = 0; i < r * k; ++i) scanf(\"%lld\", &a[i]);\n    for (int i = 0; i < k * c; ++i) scanf(\"%lld\", &b[i]);\n\n    /* TODO: compute and print M = A * B */\n    free(a);\n    free(b);\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int r, k, c;\n    if (scanf(\"%d %d %d\", &r, &k, &c) != 3 || r <= 0 || k <= 0 || c <= 0) return 0;\n\n    long long *a = malloc((size_t)r * (size_t)k * sizeof(long long));\n    long long *b = malloc((size_t)k * (size_t)c * sizeof(long long));\n    if (a == NULL || b == NULL) {\n        free(a);\n        free(b);\n        return 1;\n    }\n\n    for (int i = 0; i < r * k; ++i) {\n        if (scanf(\"%lld\", &a[i]) != 1) {\n            free(a);\n            free(b);\n            return 0;\n        }\n    }\n    for (int i = 0; i < k * c; ++i) {\n        if (scanf(\"%lld\", &b[i]) != 1) {\n            free(a);\n            free(b);\n            return 0;\n        }\n    }\n\n    for (int i = 0; i < r; ++i) {\n        for (int j = 0; j < c; ++j) {\n            long long sum = 0;\n            for (int t = 0; t < k; ++t) {\n                sum += a[i * k + t] * b[t * c + j];\n            }\n            if (j > 0) putchar(' ');\n            printf(\"%lld\", sum);\n        }\n        putchar('\\n');\n    }\n\n    free(a);\n    free(b);\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            [
                                'sample_01',
                                "2 3 2\n1 2 3\n4 5 6\n7 8\n9 10\n11 12\n",
                                "58 64\n139 154\n",
                            ],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Matrices',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            [
                                'mat_1x1',
                                "1 1 1\n-6\n7\n",
                                "-42\n",
                            ],
                            [
                                'mat_identity',
                                "3 3 3\n1 0 0\n0 1 0\n0 0 1\n5 -2 8\n0 3 1\n9 4 -7\n",
                                "5 -2 8\n0 3 1\n9 4 -7\n",
                            ],
                            [
                                'mat_rect',
                                "2 2 3\n2 -1\n0 3\n1 4 0\n-2 5 3\n",
                                "4 3 -3\n-6 15 9\n",
                            ],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Larger Values (64-bit)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            [
                                'mat_large_01',
                                "2 2 2\n10000 10000\n-10000 10000\n10000 -10000\n10000 10000\n",
                                "200000000 0\n0 200000000\n",
                            ],
                            [
                                'mat_large_02',
                                "1 4 1\n10000 10000 10000 10000\n10000\n10000\n10000\n10000\n",
                                "400000000\n",
                            ],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 9. Array — Repeating-Key Vector Encryption
            // =================================================================
            [
                'slug' => 'array-repeating-key-encryption',
                'title' => 'Repeating-Key Text Encryption',
                'difficulty' => ProblemDifficulty::Intermediate,
                'topic_tags' => ['Arrays', 'Strings', 'Modulo', 'Cryptography'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "You are given an integer key vector \$\\mathbf{K} = [k_0, k_1, \\dots, k_{M-1}]\$ of length \$M\$ and a plaintext string \$S\$ of length \$N\$ consisting of uppercase English letters (`A`–`Z`).\n\nEncrypt the text by shifting each character \$S[i]\$ forward by the corresponding key value \$k_{i \\bmod M}\$, repeating the key vector cyclically to match the text length:\n\n\$\$C[i] = \\text{'A'} + ((S[i] - \\text{'A'} + k_{i \\bmod M}) \\bmod 26)\$\$\n\nFor example, if \$S\$ has length 10 (`HELLOWORLD`) and \$\\mathbf{K} = [1, 2]\$ has length 2, the key repeats 5 times (`1, 2, 1, 2, 1, 2, 1, 2, 1, 2`) and shifts each letter by its aligned key value.",
                'input_format_md' => "- Line 1: an integer \$M\$ (the length of the encryption key vector)\n- Line 2: \$M\$ space-separated non-negative integers \$k_0, k_1, \\dots, k_{M-1}\$\n- Line 3: a single uppercase string \$S\$ (`A`–`Z`, no spaces)",
                'output_format_md' => 'Output a single line containing the encrypted uppercase string $C$.',
                'constraints_md' => "- **Subtask 1 (60 points):** \$1 \\le M \\le 100\$, \$1 \\le |S| \\le 1\\,000\$, and no shifted letter exceeds `'Z'` (simple addition `S[i] + K[i % M]` works without wrap-around)\n- **Subtask 2 (40 points):** \$1 \\le M \\le 1\\,000\$, \$1 \\le |S| \\le 10^5\$, \$0 \\le k_j \\le 10^9\$ (requires cyclic `'Z'` → `'A'` wrap-around via `% 26`)",
                'starter_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int m;\n    if (scanf(\"%d\", &m) != 1 || m <= 0) return 0;\n\n    long long *key = malloc((size_t)m * sizeof(long long));\n    if (key == NULL) return 1;\n    for (int i = 0; i < m; ++i) scanf(\"%lld\", &key[i]);\n\n    /* TODO: read uppercase text and encrypt it using key repeated cyclically */\n    free(key);\n    return 0;\n}\n",
                'reference_code' => "#include <ctype.h>\n#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int m;\n    if (scanf(\"%d\", &m) != 1 || m <= 0) return 0;\n\n    long long *key = malloc((size_t)m * sizeof(long long));\n    if (key == NULL) return 1;\n\n    for (int i = 0; i < m; ++i) {\n        if (scanf(\"%lld\", &key[i]) != 1) {\n            free(key);\n            return 0;\n        }\n    }\n\n    int ch;\n    while ((ch = getchar()) != EOF && isspace((unsigned char)ch)) {\n        /* skip leading whitespace */\n    }\n\n    size_t i = 0;\n    while (ch != EOF && !isspace((unsigned char)ch)) {\n        long long shift = key[i % (size_t)m] % 26;\n        char encrypted = (char)('A' + ((ch - 'A' + shift) % 26));\n        putchar(encrypted);\n        ++i;\n        ch = getchar();\n    }\n    putchar('\\n');\n\n    free(key);\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            ['sample_01', "2\n1 2\nHELLOWORLD\n", $this->encryptShift('HELLOWORLD', [1, 2])."\n"],
                            ['sample_02', "3\n1 2 3\nXYZ\n", $this->encryptShift('XYZ', [1, 2, 3])."\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: No Alphabet Wrap-Around',
                        'points' => 60,
                        'is_sample' => false,
                        'cases' => [
                            ['enc_01', "2\n1 2\nAAAAAAAAAA\n", $this->encryptShift('AAAAAAAAAA', [1, 2])."\n"],
                            ['enc_02', "3\n0 1 2\nPOLTERA\n", $this->encryptShift('POLTERA', [0, 1, 2])."\n"],
                            ['enc_03', "4\n1 0 2 3\nALGORITHMS\n", $this->encryptShift('ALGORITHMS', [1, 0, 2, 3])."\n"],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Wrap-Around & Large Keys',
                        'points' => 40,
                        'is_sample' => false,
                        'cases' => [
                            ['wrap_01', "2\n5 10\nZZYYXX\n", $this->encryptShift('ZZYYXX', [5, 10])."\n"],
                            ['wrap_02', "3\n26 27 52\nABCABC\n", $this->encryptShift('ABCABC', [26, 27, 52])."\n"],
                            ['wrap_03', "2\n1000000000 999999999\nPOLTERA\n", $this->encryptShift('POLTERA', [1000000000, 999999999])."\n"],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function trianglePattern(int $n): string
    {
        $out = '';
        for ($i = 1; $i <= $n; $i++) {
            $out .= str_repeat('*', $i)."\n";
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $key
     */
    private function encryptShift(string $text, array $key): string
    {
        $m = count($key);
        $result = '';
        for ($i = 0, $len = strlen($text); $i < $len; $i++) {
            $shift = $key[$i % $m] % 26;
            $result .= chr(ord('A') + ((ord($text[$i]) - ord('A') + $shift) % 26));
        }

        return $result;
    }
}
