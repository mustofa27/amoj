<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Sso\PolteraSsoClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class SyncSsoLecturersCommand extends Command
{
    protected $signature = 'sso:sync-lecturers
        {--search= : Optional search query (name, email, or NIP)}
        {--per-page=50 : Page size (1-100)}';

    protected $description = 'Sync lecturer accounts from the Poltera SSO Application Data API (/api/lecturers)';

    public function handle(PolteraSsoClient $sso): int
    {
        if (! $sso->hasApplicationCredentials()) {
            $this->error('SSO_CLIENT_ID and SSO_CLIENT_SECRET must be configured in .env.');

            return self::FAILURE;
        }

        $search = $this->option('search') ? (string) $this->option('search') : null;
        $perPage = max(1, min(100, (int) $this->option('per-page')));

        $page = 1;
        $created = 0;
        $updated = 0;
        $skipped = 0;

        try {
            do {
                $response = $sso->listLecturers($search, $perPage, $page);
                $items = $response['data'];
                $lastPage = max(1, (int) ($response['meta']['last_page'] ?? 1));

                foreach ($items as $row) {
                    $sub = isset($row['id']) ? trim((string) $row['id']) : '';
                    $email = isset($row['email']) ? strtolower(trim((string) $row['email'])) : '';
                    $name = isset($row['name']) ? trim((string) $row['name']) : '';

                    if ($sub === '' || $email === '' || $name === '') {
                        $skipped++;

                        continue;
                    }

                    $nip = isset($row['nip']) && trim((string) $row['nip']) !== '' ? trim((string) $row['nip']) : null;
                    $department = isset($row['department']) && trim((string) $row['department']) !== '' ? trim((string) $row['department']) : null;
                    $isActive = (bool) ($row['is_active'] ?? true);

                    $existing = User::query()
                        ->where('sso_sub', $sub)
                        ->orWhere('email', $email)
                        ->first();

                    if ($existing) {
                        $existing->forceFill([
                            'sso_sub' => $sub,
                            'name' => $name,
                            'sso_user_type' => 'employee',
                            'sso_nip' => $nip,
                            'sso_department' => $department,
                            'is_active' => $isActive,
                        ])->save();
                        $updated++;
                    } else {
                        User::create([
                            'sso_sub' => $sub,
                            'nim' => null,
                            'name' => $name,
                            'email' => $email,
                            'role' => UserRole::Lecturer,
                            'sso_user_type' => 'employee',
                            'sso_nip' => $nip,
                            'sso_department' => $department,
                            'is_active' => $isActive,
                            'email_verified_at' => now(),
                            'password' => Hash::make(Str::random(40)),
                        ]);
                        $created++;
                    }
                }

                $page++;
            } while ($page <= $lastPage);
        } catch (Throwable $e) {
            $this->error('Failed syncing lecturers from Poltera SSO: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Lecturers Created', (string) $created);
        $this->components->twoColumnDetail('Lecturers Updated', (string) $updated);
        $this->components->twoColumnDetail('Skipped', (string) $skipped);

        return self::SUCCESS;
    }
}
