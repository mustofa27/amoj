# AMOJ — Academic Online Judge

An Informatics Engineering **Lab Practicum & Timed Exam Online Judge** built with **Laravel 12, Inertia.js, Vue 3, TypeScript, Tailwind CSS, Monaco Editor, PostgreSQL 16, Judge0 CE, and Dolos Tree-sitter AST**.

## Core Capabilities

- **3 Academic Roles**: Lecturer (full control, publishing, language registry), Teaching Assistant / *Asprak* (assigned classes, test-case validation, plagiarism review), and Student (NIM/email sign-in).
- **Problem Bank & Reference Validator**: Markdown + KaTeX math problem editor with live preview, IOI-style Subtasks, ZIP `.in`/`.out`/`.ans` test-case importer, and Judge0 model-solution verification before publishing.
- **Lab Practicums & Locked-Down Exams**:
  - **Lab Mode**: Custom input runner (`Run Code`), immediate subtask verdicts, unlimited retries.
  - **Exam Mode**: Prioritized Judge0 queue (`judge-high`), Join PIN attendance check-in, campus IP/CIDR whitelist, configurable feedback hiding (`sample_only` / `deferred`), cooldowns, and max-attempt limits.
  - **Scoring**: Highest-single-submission score per problem across IOI subtasks (`AC`, `PA`, `WA`, `TLE`, `MLE`, `RE`, `CE`).
- **Built-in C/C++ Plagiarism Workbench**:
  - Production **Dolos** Tree-sitter C/C++ AST HTTP sidecar (`PLAGIARISM_DRIVER=dolos`) + zero-Docker **C/C++ Normalized Winnowing** engine (`PLAGIARISM_DRIVER=token`).
  - Automatic starter-code boilerplate exclusion, similarity clusters, and a **Side-by-Side Highlighted Diff** review workflow.
- **AI Use Review**: Scores each submission from recorded editor activity (outside pastes, time away, typing speed, chatbot wording) and from saved work (pace, sudden rewrites, style changes, techniques unusual for the class) so staff know what to review first. Finished sessions can be checked with **Check submissions**. Students see a notice, grades are never changed automatically, and only staff decisions reach the gradebook. Disable with `AI_DETECTION_ENABLED=false`.
- **Gradebook Export**: One-click Excel-ready UTF-8 CSV export with NIM, attendance, per-problem scores, totals, and staff-reviewed plagiarism and AI use flags.

## Local Development Quickstart

```bash
composer install
npm install
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Visit `http://127.0.0.1:8000/login` with the seeded demo accounts (all passwords: `password`):
- **Lecturer**: `lecturer@amoj.local`
- **Teaching Assistant**: `ta@amoj.local` (or NIM `23010001`)
- **Student**: `student@amoj.local` (or NIM `25010101`) — enrolled in **IF101 (IF-A)** with an active Lab Practicum and Midterm Exam (PIN: `202601`).

## Operational Commands

```bash
php artisan amoj:health                # Check DB, storage, Judge0 CE, and Dolos
php artisan judge0:ping --smoke-test   # Compile & execute C++ A+B on Judge0 CE
php artisan amoj:load-test --count=80  # Simulate 80 concurrent student submissions
php artisan test                       # Run full automated PHPUnit suite
```

## Production Deployment

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for the complete Ubuntu Linux VPS + Docker + Judge0 CE + Caddy HTTPS deployment guide and automated backup setup.
