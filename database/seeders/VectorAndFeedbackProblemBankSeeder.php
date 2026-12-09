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

class VectorAndFeedbackProblemBankSeeder extends Seeder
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
            $this->command?->error('Ensure at least one Lecturer user and LanguageSeeder exist before running VectorAndFeedbackProblemBankSeeder.');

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
            // 1. Construct the Vector (1D Neighbor Reconstruction)
            // =================================================================
            [
                'slug' => 'array-construct-vector',
                'title' => 'Construct the Vector',
                'difficulty' => ProblemDifficulty::Intermediate,
                'topic_tags' => ['Arrays', 'Vectors', 'Linked Structure', 'Simulation'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "A hidden 1D vector contains \$N\$ distinct positive integers arranged from left to right.\n\nInstead of giving you the vector directly, you are given \$N\$ rows in arbitrary order. Each row describes one number \$X\$ along with its immediate **left neighbour** \$L\$ and immediate **right neighbour** \$R\$ in the format:\n\n`L X R`\n\nIf a number is at the leftmost position, its left neighbour is `-1`. If it is at the rightmost position, its right neighbour is `-1`.\n\nReconstruct and output the vector in its exact left-to-right order.",
                'input_format_md' => "- Line 1: an integer \$N\$ (the size of the vector)\n- Next \$N\$ lines: three space-separated integers \$L_i\$, \$X_i\$, and \$R_i\$ (left neighbour, the number itself, right neighbour). Outer boundary neighbours are marked with `-1`. Rows may be given in any order.",
                'output_format_md' => 'Output a single line containing the $N$ space-separated integers of the vector in left-to-right order.',
                'constraints_md' => "- All \$N\$ numbers \$X_i\$ are distinct positive integers (\$1 \\le X_i \\le 10^9\$)\n- The input is guaranteed to form a valid single vector of length \$N\$\n- **Subtask 1 (50 points):** \$1 \\le N \\le 500\$ (\$O(N^2)\$ search passes)\n- **Subtask 2 (50 points):** \$1 \\le N \\le 10^5\$ (requires \$O(N)\$ hash map or \$O(N \\log N)\$ lookup)",
                'starter_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1) return 0;\n\n    /* Each of the next n lines contains: left_neighbour number right_neighbour */\n    /* TODO: reconstruct and print the vector from left to right */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <stdlib.h>\n\ntypedef struct {\n    long long x;\n    long long r;\n} Node;\n\nstatic int cmp_node(const void *a, const void *b) {\n    long long xa = ((const Node *)a)->x;\n    long long xb = ((const Node *)b)->x;\n    return (xa > xb) - (xa < xb);\n}\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1 || n <= 0) return 0;\n\n    Node *nodes = malloc((size_t)n * sizeof(Node));\n    if (nodes == NULL) return 1;\n\n    long long head = -1;\n    for (int i = 0; i < n; ++i) {\n        long long l, x, r;\n        if (scanf(\"%lld %lld %lld\", &l, &x, &r) != 3) {\n            free(nodes);\n            return 0;\n        }\n        nodes[i].x = x;\n        nodes[i].r = r;\n        if (l == -1) {\n            head = x;\n        }\n    }\n\n    qsort(nodes, (size_t)n, sizeof(Node), cmp_node);\n\n    long long cur = head;\n    for (int i = 0; i < n && cur != -1; ++i) {\n        if (i > 0) putchar(' ');\n        printf(\"%lld\", cur);\n        Node key = { cur, 0 };\n        Node *found = bsearch(&key, nodes, (size_t)n, sizeof(Node), cmp_node);\n        cur = (found != NULL) ? found->r : -1;\n    }\n    putchar('\\n');\n\n    free(nodes);\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            $this->buildVector1dCase('sample_01', [10, 20, 30, 40], 101),
                            $this->buildVector1dCase('sample_02', [5, 1, 9], 202),
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Vectors (N <= 500)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            $this->buildVector1dCase('vec1d_single', [42], 301),
                            $this->buildVector1dCase('vec1d_two', [100, 7], 302),
                            $this->buildVector1dCase('vec1d_small_8', [17, 3, 99, 42, 8, 56, 21, 64], 303),
                            $this->buildVector1dCase('vec1d_med_100', $this->generateDistinctPositives(100, 1000, 304), 305),
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Large Vectors (N <= 100,000)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            $this->buildVector1dCase('vec1d_large_1000', $this->generateDistinctPositives(1000, 1000000000, 401), 402),
                            $this->buildVector1dCase('vec1d_large_3000', $this->generateDistinctPositives(3000, 1000000000, 403), 404),
                            $this->buildVector1dCase('vec1d_large_10000', $this->generateDistinctPositives(10000, 1000000000, 405), 406),
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 2. Construct the 2D Matrix (4-Neighbor Grid Reconstruction)
            // =================================================================
            [
                'slug' => 'array-construct-matrix-2d',
                'title' => 'Construct the 2D Matrix',
                'difficulty' => ProblemDifficulty::Advanced,
                'topic_tags' => ['Arrays', '2D Arrays', 'Matrices', 'Grid Reconstruction'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "This is the 2-dimensional version of **Construct the Vector**.\n\nA hidden matrix of size \$R \\times C\$ contains \$R \\cdot C\$ distinct positive integers. Instead of giving you the matrix directly, you are given \$R \\cdot C\$ rows in arbitrary order. Each row describes one number \$X\$ along with its 4 orthogonal neighbours — **Up** (\$U\$), **Down** (\$D\$), **Left** (\$L\$), and **Right** (\$R_{nb}\$) — in the format:\n\n`X U D L R`\n\n```\n      U\n    L X R\n      D\n```\n\nIf a cell lies on an outer edge of the matrix, any missing neighbour outside the boundary is marked with `-1`:\n- Top row cells have `U = -1`\n- Bottom row cells have `D = -1`\n- Leftmost column cells have `L = -1`\n- Rightmost column cells have `R = -1`\n\nReconstruct and output the \$R \\times C\$ matrix row by row (from top to bottom, left to right).",
                'input_format_md' => "- Line 1: two space-separated integers \$R\$ and \$C\$ (number of rows and columns)\n- Next \$R \\times C\$ lines: five space-separated integers `X U D L R` (the number itself, followed by its Up, Down, Left, and Right neighbours; `-1` if on the outer boundary). Rows may be given in any order.",
                'output_format_md' => 'Output $R$ lines, each containing $C$ space-separated integers representing the reconstructed matrix.',
                'constraints_md' => "- All \$R \\cdot C\$ numbers \$X\$ are distinct positive integers (\$1 \\le X \\le 10^9\$)\n- The input is guaranteed to form a valid \$R \\times C\$ grid\n- **Subtask 1 (50 points):** \$1 \\le R, C \\le 10\$\n- **Subtask 2 (50 points):** \$1 \\le R, C \\le 100\$ (\$R \\cdot C \\le 10\\,000\$)",
                'starter_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int rows, cols;\n    if (scanf(\"%d %d\", &rows, &cols) != 2) return 0;\n\n    /* Each of the next rows * cols lines contains: X U D L R */\n    /* TODO: find the top-left cell (U == -1 && L == -1) and reconstruct the R x C matrix */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <stdlib.h>\n\ntypedef struct {\n    long long x;\n    long long d;\n    long long r;\n} Cell;\n\nstatic int cmp_cell(const void *a, const void *b) {\n    long long xa = ((const Cell *)a)->x;\n    long long xb = ((const Cell *)b)->x;\n    return (xa > xb) - (xa < xb);\n}\n\nint main(void) {\n    int rows, cols;\n    if (scanf(\"%d %d\", &rows, &cols) != 2 || rows <= 0 || cols <= 0) return 0;\n\n    int total = rows * cols;\n    Cell *cells = malloc((size_t)total * sizeof(Cell));\n    if (cells == NULL) return 1;\n\n    long long top_left = -1;\n    for (int i = 0; i < total; ++i) {\n        long long x, u, d, l, r;\n        if (scanf(\"%lld %lld %lld %lld %lld\", &x, &u, &d, &l, &r) != 5) {\n            free(cells);\n            return 0;\n        }\n        cells[i].x = x;\n        cells[i].d = d;\n        cells[i].r = r;\n        if (u == -1 && l == -1) {\n            top_left = x;\n        }\n    }\n\n    qsort(cells, (size_t)total, sizeof(Cell), cmp_cell);\n\n    long long row_head = top_left;\n    for (int r = 0; r < rows && row_head != -1; ++r) {\n        long long cur = row_head;\n        for (int c = 0; c < cols && cur != -1; ++c) {\n            if (c > 0) putchar(' ');\n            printf(\"%lld\", cur);\n            Cell key = { cur, 0, 0 };\n            Cell *found = bsearch(&key, cells, (size_t)total, sizeof(Cell), cmp_cell);\n            cur = (found != NULL) ? found->r : -1;\n        }\n        putchar('\\n');\n        Cell key = { row_head, 0, 0 };\n        Cell *head_cell = bsearch(&key, cells, (size_t)total, sizeof(Cell), cmp_cell);\n        row_head = (head_cell != NULL) ? head_cell->d : -1;\n    }\n\n    free(cells);\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            $this->buildMatrix2dCase('sample_01', [[1, 2, 3], [4, 5, 6]], 501),
                            $this->buildMatrix2dCase('sample_02', [[10, 20], [30, 40]], 502),
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Matrices (R, C <= 10)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            $this->buildMatrix2dCase('mat2d_1x1', [[99]], 601),
                            $this->buildMatrix2dCase('mat2d_1x5', [[11, 22, 33, 44, 55]], 602),
                            $this->buildMatrix2dCase('mat2d_4x1', [[8], [3], [15], [27]], 603),
                            $this->buildMatrix2dCase('mat2d_4x5', $this->generateMatrix(4, 5, 1000, 604), 605),
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Larger Matrices (R, C <= 100)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            $this->buildMatrix2dCase('mat2d_15x20', $this->generateMatrix(15, 20, 1000000000, 701), 702),
                            $this->buildMatrix2dCase('mat2d_35x40', $this->generateMatrix(35, 40, 1000000000, 703), 704),
                            $this->buildMatrix2dCase('mat2d_70x70', $this->generateMatrix(70, 70, 1000000000, 705), 706),
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 3. Spot the Liar Number
            // =================================================================
            [
                'slug' => 'array-spot-the-liar',
                'title' => 'Spot the Liar Number',
                'difficulty' => ProblemDifficulty::Intermediate,
                'topic_tags' => ['Arrays', 'Vectors', 'Verification', 'Simulation'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "This is the opposite of **Construct the Vector**.\n\nYou are given a vector \$A = [A_0, A_1, \\dots, A_{N-1}]\$ of \$N\$ distinct positive integers in their **true** left-to-right order.\n\nNext, each of the \$N\$ numbers reports its immediate left neighbour \$L\$ and immediate right neighbour \$R\$ in the format:\n\n`L X R`\n\n(where `-1` means the number claims to be on the outer boundary on that side). The report rows may be given in any order.\n\nExactly **one** number is telling a lie — meaning its reported left neighbour \$L\$, its reported right neighbour \$R\$, or both do not match its actual neighbours in vector \$A\$.\n\nFind and output the number \$X\$ that is lying.",
                'input_format_md' => "- Line 1: an integer \$N\$ (the size of the vector)\n- Line 2: \$N\$ space-separated distinct positive integers \$A_0, A_1, \\dots, A_{N-1}\$ representing the true vector\n- Next \$N\$ lines: three space-separated integers \$L_i\$, \$X_i\$, and \$R_i\$ (claimed left neighbour, the number itself, claimed right neighbour), in arbitrary order.",
                'output_format_md' => 'Output a single integer: the number $X$ that told a lie about its neighbour(s).',
                'constraints_md' => "- All \$N\$ elements in \$A\$ are distinct positive integers (\$1 \\le A_i \\le 10^9\$)\n- Every element of \$A\$ appears exactly once as \$X_i\$ in the \$N\$ report lines\n- Exactly one number reports an incorrect left and/or right neighbour\n- **Subtask 1 (50 points):** \$1 \\le N \\le 500\$ (\$O(N^2)\$ passes)\n- **Subtask 2 (50 points):** \$1 \\le N \\le 10^5\$ (requires \$O(N)\$ hash map or \$O(N \\log N)\$ lookup)",
                'starter_code' => "#include <stdio.h>\n#include <stdlib.h>\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1 || n <= 0) return 0;\n\n    long long *a = malloc((size_t)n * sizeof(long long));\n    if (a == NULL) return 1;\n    for (int i = 0; i < n; ++i) {\n        scanf(\"%lld\", &a[i]);\n    }\n\n    /* Next n lines contain: claimed_left number claimed_right */\n    /* TODO: find and print the number whose claimed neighbours do not match array a */\n    free(a);\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <stdlib.h>\n\ntypedef struct {\n    long long val;\n    int idx;\n} Entry;\n\nstatic int cmp_entry(const void *a, const void *b) {\n    long long va = ((const Entry *)a)->val;\n    long long vb = ((const Entry *)b)->val;\n    return (va > vb) - (va < vb);\n}\n\nint main(void) {\n    int n;\n    if (scanf(\"%d\", &n) != 1 || n <= 0) return 0;\n\n    long long *a = malloc((size_t)n * sizeof(long long));\n    Entry *entries = malloc((size_t)n * sizeof(Entry));\n    if (a == NULL || entries == NULL) {\n        free(a);\n        free(entries);\n        return 1;\n    }\n\n    for (int i = 0; i < n; ++i) {\n        if (scanf(\"%lld\", &a[i]) != 1) {\n            free(a);\n            free(entries);\n            return 0;\n        }\n        entries[i].val = a[i];\n        entries[i].idx = i;\n    }\n\n    qsort(entries, (size_t)n, sizeof(Entry), cmp_entry);\n\n    for (int i = 0; i < n; ++i) {\n        long long l, x, r;\n        if (scanf(\"%lld %lld %lld\", &l, &x, &r) != 3) break;\n        Entry key = { x, 0 };\n        Entry *found = bsearch(&key, entries, (size_t)n, sizeof(Entry), cmp_entry);\n        if (found != NULL) {\n            int idx = found->idx;\n            long long true_l = (idx > 0) ? a[idx - 1] : -1;\n            long long true_r = (idx + 1 < n) ? a[idx + 1] : -1;\n            if (l != true_l || r != true_r) {\n                printf(\"%lld\\n\", x);\n                break;\n            }\n        }\n    }\n\n    free(a);\n    free(entries);\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            $this->buildLiarCase('sample_01', [10, 20, 30, 40], 2, 20, 99, 801),
                            $this->buildLiarCase('sample_02', [7, 14, 21], 0, 14, 21, 802),
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Small Vectors & Edge Cases (N <= 500)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            $this->buildLiarCase('liar_single', [55], 0, -1, 55, 901),
                            $this->buildLiarCase('liar_left_boundary', [12, 25, 38, 41, 59], 0, 25, 25, 902),
                            $this->buildLiarCase('liar_right_boundary', [12, 25, 38, 41, 59], 4, 41, 12, 903),
                            $this->buildLiarCase('liar_swapped', [5, 15, 25, 35, 45, 55], 3, 45, 25, 904),
                            $this->buildLiarCase('liar_false_boundary', [9, 18, 27, 36, 45], 2, -1, 36, 905),
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Large Vectors (N <= 100,000)',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            $this->buildLiarCaseFromGenerated('liar_large_1000', 1000, 487, 'right_wrong', 1001),
                            $this->buildLiarCaseFromGenerated('liar_large_3000', 3000, 2999, 'boundary_wrong', 1002),
                            $this->buildLiarCaseFromGenerated('liar_large_10000', 10000, 0, 'boundary_wrong', 1003),
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 4. Input/Output — Pesan dan Kesan Mata Kuliah
            // =================================================================
            [
                'slug' => 'io-pesan-kesan-mata-kuliah',
                'title' => 'Pesan dan Kesan Mata Kuliah',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Input/Output', 'Strings'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Write a program that reads two lines of text from standard input:\n1. Line 1: your **pesan** (message) for this course.\n2. Line 2: your **kesan** (impression) of this course.\n\nOutput a single line combining both inputs using the exact template:\n\n`pesan saya untuk mata kuliah ini adalah <pesan> dan kesan saya untuk mata kuliah ini adalah <kesan>`\n\nPay close attention to exact lowercase spelling and spacing.",
                'input_format_md' => "- Line 1: a non-empty string representing `pesan` (may contain spaces in Subtask 2)\n- Line 2: a non-empty string representing `kesan` (may contain spaces in Subtask 2)",
                'output_format_md' => 'Output a single line: `pesan saya untuk mata kuliah ini adalah <pesan> dan kesan saya untuk mata kuliah ini adalah <kesan>`',
                'constraints_md' => "- **Subtask 1 (50 points):** Single-word `pesan` and `kesan` with no spaces (\$1 \\le |\\text{pesan}|, |\\text{kesan}| \\le 50\$)\n- **Subtask 2 (50 points):** Full sentences that may contain spaces and punctuation (\$1 \\le |\\text{pesan}|, |\\text{kesan}| \\le 200\$, use `fgets`)",
                'starter_code' => "#include <stdio.h>\n#include <string.h>\n\nint main(void) {\n    char pesan[256], kesan[256];\n    /* TODO: read two lines (pesan and kesan) and print the formatted sentence */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <string.h>\n\nint main(void) {\n    char pesan[512], kesan[512];\n    if (fgets(pesan, sizeof(pesan), stdin) != NULL &&\n        fgets(kesan, sizeof(kesan), stdin) != NULL) {\n        pesan[strcspn(pesan, \"\\r\\n\")] = '\\0';\n        kesan[strcspn(kesan, \"\\r\\n\")] = '\\0';\n        printf(\"pesan saya untuk mata kuliah ini adalah %s dan kesan saya untuk mata kuliah ini adalah %s\\n\",\n               pesan, kesan);\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            [
                                'sample_01',
                                "semangat\nseru\n",
                                "pesan saya untuk mata kuliah ini adalah semangat dan kesan saya untuk mata kuliah ini adalah seru\n",
                            ],
                            [
                                'sample_02',
                                "tetap pertahankan praktikumnya\nsangat menyenangkan dan menantang\n",
                                "pesan saya untuk mata kuliah ini adalah tetap pertahankan praktikumnya dan kesan saya untuk mata kuliah ini adalah sangat menyenangkan dan menantang\n",
                            ],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Single-Word Inputs',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            [
                                'word_01',
                                "mantap\nkeren\n",
                                "pesan saya untuk mata kuliah ini adalah mantap dan kesan saya untuk mata kuliah ini adalah keren\n",
                            ],
                            [
                                'word_02',
                                "sukses\nmenarik\n",
                                "pesan saya untuk mata kuliah ini adalah sukses dan kesan saya untuk mata kuliah ini adalah menarik\n",
                            ],
                            [
                                'word_03',
                                "terbaik\nbermanfaat\n",
                                "pesan saya untuk mata kuliah ini adalah terbaik dan kesan saya untuk mata kuliah ini adalah bermanfaat\n",
                            ],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Multi-Word Full Sentences',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            [
                                'sent_01',
                                "semoga latihan soalnya semakin banyak\nmaterinya mudah dipahami dan aplikatif\n",
                                "pesan saya untuk mata kuliah ini adalah semoga latihan soalnya semakin banyak dan kesan saya untuk mata kuliah ini adalah materinya mudah dipahami dan aplikatif\n",
                            ],
                            [
                                'sent_02',
                                "terus tingkatkan kualitas praktikum di lab\nbelajar algoritma jadi jauh lebih seru\n",
                                "pesan saya untuk mata kuliah ini adalah terus tingkatkan kualitas praktikum di lab dan kesan saya untuk mata kuliah ini adalah belajar algoritma jadi jauh lebih seru\n",
                            ],
                            [
                                'sent_03',
                                "perbanyak studi kasus nyata di industri\npenjelasannya runtut, jelas, dan memotivasi\n",
                                "pesan saya untuk mata kuliah ini adalah perbanyak studi kasus nyata di industri dan kesan saya untuk mata kuliah ini adalah penjelasannya runtut, jelas, dan memotivasi\n",
                            ],
                        ],
                    ],
                ],
            ],

            // =================================================================
            // 5. Input/Output — Kritik dan Saran untuk Ahmad Mustofa
            // =================================================================
            [
                'slug' => 'io-kritik-saran-dosen',
                'title' => 'Kritik dan Saran untuk Ahmad Mustofa',
                'difficulty' => ProblemDifficulty::Basic,
                'topic_tags' => ['Input/Output', 'Strings'],
                'time_limit_ms' => 1000,
                'memory_limit_kb' => 262144,
                'statement_md' => "Write a program that reads two lines of feedback addressed to your lecturer **Ahmad Mustofa**:\n1. Line 1: your **kritik** (critique).\n2. Line 2: your **saran** (suggestion).\n\nOutput a single line combining both inputs using the exact template:\n\n`kritik saya untuk Bapak Ahmad Mustofa adalah <kritik> dan saran saya untuk Bapak Ahmad Mustofa adalah <saran>`\n\nPay close attention to exact capitalization and spacing.",
                'input_format_md' => "- Line 1: a non-empty string representing `kritik` (may contain spaces in Subtask 2)\n- Line 2: a non-empty string representing `saran` (may contain spaces in Subtask 2)",
                'output_format_md' => 'Output a single line: `kritik saya untuk Bapak Ahmad Mustofa adalah <kritik> dan saran saya untuk Bapak Ahmad Mustofa adalah <saran>`',
                'constraints_md' => "- **Subtask 1 (50 points):** Single-word `kritik` and `saran` with no spaces (\$1 \\le |\\text{kritik}|, |\\text{saran}| \\le 50\$)\n- **Subtask 2 (50 points):** Full sentences that may contain spaces and punctuation (\$1 \\le |\\text{kritik}|, |\\text{saran}| \\le 200\$, use `fgets`)",
                'starter_code' => "#include <stdio.h>\n#include <string.h>\n\nint main(void) {\n    char kritik[256], saran[256];\n    /* TODO: read two lines (kritik and saran) and print the formatted sentence */\n    return 0;\n}\n",
                'reference_code' => "#include <stdio.h>\n#include <string.h>\n\nint main(void) {\n    char kritik[512], saran[512];\n    if (fgets(kritik, sizeof(kritik), stdin) != NULL &&\n        fgets(saran, sizeof(saran), stdin) != NULL) {\n        kritik[strcspn(kritik, \"\\r\\n\")] = '\\0';\n        saran[strcspn(saran, \"\\r\\n\")] = '\\0';\n        printf(\"kritik saya untuk Bapak Ahmad Mustofa adalah %s dan saran saya untuk Bapak Ahmad Mustofa adalah %s\\n\",\n               kritik, saran);\n    }\n    return 0;\n}\n",
                'subtasks' => [
                    [
                        'name' => 'Sample Cases',
                        'points' => 0,
                        'is_sample' => true,
                        'cases' => [
                            [
                                'sample_01',
                                "cepat\npelan\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah cepat dan saran saya untuk Bapak Ahmad Mustofa adalah pelan\n",
                            ],
                            [
                                'sample_02',
                                "tempo penjelasan kadang terlalu cepat\nberikan lebih banyak contoh sebelum tugas\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah tempo penjelasan kadang terlalu cepat dan saran saya untuk Bapak Ahmad Mustofa adalah berikan lebih banyak contoh sebelum tugas\n",
                            ],
                        ],
                    ],
                    [
                        'name' => 'Subtask 1: Single-Word Inputs',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            [
                                'word_01',
                                "singkat\njelas\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah singkat dan saran saya untuk Bapak Ahmad Mustofa adalah jelas\n",
                            ],
                            [
                                'word_02',
                                "padat\nsantai\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah padat dan saran saya untuk Bapak Ahmad Mustofa adalah santai\n",
                            ],
                            [
                                'word_03',
                                "tegas\nramah\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah tegas dan saran saya untuk Bapak Ahmad Mustofa adalah ramah\n",
                            ],
                        ],
                    ],
                    [
                        'name' => 'Subtask 2: Multi-Word Full Sentences',
                        'points' => 50,
                        'is_sample' => false,
                        'cases' => [
                            [
                                'sent_01',
                                "deadline tugas kadang terasa mepet\ntambahkan waktu pengerjaan untuk soal sulit\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah deadline tugas kadang terasa mepet dan saran saya untuk Bapak Ahmad Mustofa adalah tambahkan waktu pengerjaan untuk soal sulit\n",
                            ],
                            [
                                'sent_02',
                                "suara di belakang kelas kurang terdengar\ngunakan mikrofon atau font proyektor yang lebih besar\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah suara di belakang kelas kurang terdengar dan saran saya untuk Bapak Ahmad Mustofa adalah gunakan mikrofon atau font proyektor yang lebih besar\n",
                            ],
                            [
                                'sent_03',
                                "soal latihan langsung melompat ke tingkat lanjut\nsertakan latihan pemanasan bertahap di setiap pertemuan\n",
                                "kritik saya untuk Bapak Ahmad Mustofa adalah soal latihan langsung melompat ke tingkat lanjut dan saran saya untuk Bapak Ahmad Mustofa adalah sertakan latihan pemanasan bertahap di setiap pertemuan\n",
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Deterministic LCG step (31-bit safe across all PHP platforms).
     */
    private function nextRand(int &$state): int
    {
        $state = (int) (($state * 1103515245 + 12345) & 0x7FFFFFFF);

        return $state;
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $items
     * @return array<int, T>
     */
    private function deterministicShuffle(array $items, int $seed): array
    {
        $state = $seed;
        $n = count($items);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = $this->nextRand($state) % ($i + 1);
            $tmp = $items[$i];
            $items[$i] = $items[$j];
            $items[$j] = $tmp;
        }

        return $items;
    }

    /**
     * Generate $n distinct positive integers in [1, $maxVal].
     *
     * @return array<int, int>
     */
    private function generateDistinctPositives(int $n, int $maxVal, int $seed): array
    {
        $state = $seed;
        $seen = [];
        $result = [];

        while (count($result) < $n) {
            $val = ($this->nextRand($state) % $maxVal) + 1;
            if (! isset($seen[$val])) {
                $seen[$val] = true;
                $result[] = $val;
            }
        }

        return $result;
    }

    /**
     * @return array<int, array<int, int>>
     */
    private function generateMatrix(int $rows, int $cols, int $maxVal, int $seed): array
    {
        $flat = $this->generateDistinctPositives($rows * $cols, $maxVal, $seed);
        $matrix = [];
        $idx = 0;
        for ($r = 0; $r < $rows; $r++) {
            $row = [];
            for ($c = 0; $c < $cols; $c++) {
                $row[] = $flat[$idx++];
            }
            $matrix[] = $row;
        }

        return $matrix;
    }

    /**
     * @param  array<int, int>  $vec
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildVector1dCase(string $name, array $vec, int $shuffleSeed): array
    {
        $n = count($vec);
        $rows = [];
        for ($i = 0; $i < $n; $i++) {
            $left = $i > 0 ? $vec[$i - 1] : -1;
            $right = $i + 1 < $n ? $vec[$i + 1] : -1;
            $rows[] = "{$left} {$vec[$i]} {$right}";
        }
        $rows = $this->deterministicShuffle($rows, $shuffleSeed);

        $input = $n."\n".implode("\n", $rows)."\n";
        $expected = implode(' ', $vec)."\n";

        return [$name, $input, $expected];
    }

    /**
     * @param  array<int, array<int, int>>  $matrix
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildMatrix2dCase(string $name, array $matrix, int $shuffleSeed): array
    {
        $rCount = count($matrix);
        $cCount = count($matrix[0]);
        $rows = [];
        $expectedLines = [];

        for ($r = 0; $r < $rCount; $r++) {
            $expectedLines[] = implode(' ', $matrix[$r]);
            for ($c = 0; $c < $cCount; $c++) {
                $x = $matrix[$r][$c];
                $u = $r > 0 ? $matrix[$r - 1][$c] : -1;
                $d = $r + 1 < $rCount ? $matrix[$r + 1][$c] : -1;
                $l = $c > 0 ? $matrix[$r][$c - 1] : -1;
                $rg = $c + 1 < $cCount ? $matrix[$r][$c + 1] : -1;
                $rows[] = "{$x} {$u} {$d} {$l} {$rg}";
            }
        }

        $rows = $this->deterministicShuffle($rows, $shuffleSeed);

        $input = "{$rCount} {$cCount}\n".implode("\n", $rows)."\n";
        $expected = implode("\n", $expectedLines)."\n";

        return [$name, $input, $expected];
    }

    /**
     * @param  array<int, int>  $vec
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildLiarCase(
        string $name,
        array $vec,
        int $liarIdx,
        int $fakeLeft,
        int $fakeRight,
        int $shuffleSeed,
    ): array {
        $n = count($vec);
        $rows = [];
        for ($i = 0; $i < $n; $i++) {
            $left = $i > 0 ? $vec[$i - 1] : -1;
            $right = $i + 1 < $n ? $vec[$i + 1] : -1;
            if ($i === $liarIdx) {
                $left = $fakeLeft;
                $right = $fakeRight;
            }
            $rows[] = "{$left} {$vec[$i]} {$right}";
        }

        $rows = $this->deterministicShuffle($rows, $shuffleSeed);

        $input = $n."\n".implode(' ', $vec)."\n".implode("\n", $rows)."\n";
        $expected = $vec[$liarIdx]."\n";

        return [$name, $input, $expected];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function buildLiarCaseFromGenerated(
        string $name,
        int $n,
        int $liarIdx,
        string $mode,
        int $seed,
    ): array {
        $vec = $this->generateDistinctPositives($n, 1000000000, $seed);
        $trueLeft = $liarIdx > 0 ? $vec[$liarIdx - 1] : -1;
        $trueRight = $liarIdx + 1 < $n ? $vec[$liarIdx + 1] : -1;

        $fakeLeft = $trueLeft;
        $fakeRight = $trueRight;

        if ($mode === 'right_wrong') {
            $fakeRight = $vec[($liarIdx + 2) % $n];
            if ($fakeRight === $trueRight) {
                $fakeRight = -1;
            }
        } elseif ($mode === 'boundary_wrong') {
            if ($liarIdx === 0) {
                $fakeLeft = $vec[$n - 1];
            } else {
                $fakeRight = $vec[0];
            }
        }

        return $this->buildLiarCase($name, $vec, $liarIdx, $fakeLeft, $fakeRight, $seed + 77);
    }
}
