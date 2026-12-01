<?php

namespace App\Services\Sessions;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class StudentCsvImporter
{
    /**
     * Import students into a classroom from CSV rows: nim,name,email[,password]
     *
     * @return array{created_users: int, enrolled_count: int, skipped_rows: int}
     */
    public function import(Classroom $classroom, string $csvFilePath): array
    {
        $handle = fopen($csvFilePath, 'rb');
        if ($handle === false) {
            return ['created_users' => 0, 'enrolled_count' => 0, 'skipped_rows' => 0];
        }

        $createdUsers = 0;
        $enrolledCount = 0;
        $skippedRows = 0;
        $rowIndex = 0;

        try {
            while (($row = fgetcsv($handle)) !== false) {
                $rowIndex++;
                if ($row === [null] || count($row) < 3) {
                    $skippedRows++;

                    continue;
                }

                $nim = trim((string) ($row[0] ?? ''));
                $name = trim((string) ($row[1] ?? ''));
                $email = strtolower(trim((string) ($row[2] ?? '')));
                $password = trim((string) ($row[3] ?? ''));

                // Skip header line
                if ($rowIndex === 1 && (strtolower($nim) === 'nim' || strtolower($email) === 'email')) {
                    continue;
                }

                if ($nim === '' || $name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $skippedRows++;

                    continue;
                }

                $user = User::query()
                    ->where('nim', $nim)
                    ->orWhere('email', $email)
                    ->first();

                if (! $user) {
                    $user = User::create([
                        'nim' => $nim,
                        'name' => $name,
                        'email' => $email,
                        'role' => UserRole::Student,
                        'is_active' => true,
                        'email_verified_at' => now(),
                        'password' => Hash::make($password !== '' ? $password : $nim),
                    ]);
                    $createdUsers++;
                }

                $classroom->members()->syncWithoutDetaching([
                    $user->id => ['role' => 'student'],
                ]);
                $enrolledCount++;
            }
        } finally {
            fclose($handle);
        }

        return [
            'created_users' => $createdUsers,
            'enrolled_count' => $enrolledCount,
            'skipped_rows' => $skippedRows,
        ];
    }
}
