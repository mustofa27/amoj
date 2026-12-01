<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    public function run(): void
    {
        $languages = [
            [
                'slug' => 'c-gcc',
                'name' => 'C (GCC 9.2.0)',
                'judge0_id' => 50,
                'monaco_language' => 'c',
                'file_extension' => 'c',
                'compiler_flags' => '-O2 -Wall -Wextra -std=c11',
                'starter_template' => "#include <stdio.h>\n\nint main(void) {\n    // Write your solution here\n    return 0;\n}\n",
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'slug' => 'cpp-gpp',
                'name' => 'C++ (GCC 9.2.0)',
                'judge0_id' => 54,
                'monaco_language' => 'cpp',
                'file_extension' => 'cpp',
                'compiler_flags' => '-O2 -Wall -Wextra -std=c++17',
                'starter_template' => "#include <iostream>\nusing namespace std;\n\nint main() {\n    ios::sync_with_stdio(false);\n    cin.tie(nullptr);\n\n    // Write your solution here\n    return 0;\n}\n",
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'slug' => 'python-3',
                'name' => 'Python (3.8.1)',
                'judge0_id' => 71,
                'monaco_language' => 'python',
                'file_extension' => 'py',
                'compiler_flags' => null,
                'starter_template' => "import sys\n\ndef main() -> None:\n    pass\n\nif __name__ == '__main__':\n    main()\n",
                'is_active' => false,
                'sort_order' => 3,
            ],
            [
                'slug' => 'java-openjdk',
                'name' => 'Java (OpenJDK 13.0.1)',
                'judge0_id' => 62,
                'monaco_language' => 'java',
                'file_extension' => 'java',
                'compiler_flags' => null,
                'starter_template' => "import java.util.*;\n\npublic class Main {\n    public static void main(String[] args) {\n        Scanner sc = new Scanner(System.in);\n    }\n}\n",
                'is_active' => false,
                'sort_order' => 4,
            ],
        ];

        foreach ($languages as $language) {
            Language::updateOrCreate(
                ['slug' => $language['slug']],
                $language
            );
        }
    }
}
