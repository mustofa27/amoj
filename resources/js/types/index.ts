export type UserRole = 'lecturer' | 'ta' | 'student';
export type ProblemDifficulty = 'basic' | 'intermediate' | 'advanced';
export type ValidationStatus = 'unverified' | 'running' | 'valid' | 'failed';

export interface AuthUser {
    id: number;
    nim: string | null;
    name: string;
    email: string;
    role: UserRole;
    role_label: string;
    is_staff: boolean;
}

export interface LanguageItem {
    id: number;
    slug: string;
    name: string;
    judge0_id?: number;
    monaco_language?: string;
    file_extension?: string;
    compiler_flags?: string | null;
    starter_template?: string | null;
    is_active?: boolean;
    sort_order?: number;
}

export interface DashboardStats {
    students: number;
    tas: number;
    lecturers: number;
    active_languages: number;
    problems: number;
}

export interface ProblemSummary {
    id: number;
    slug: string;
    title: string;
    difficulty: ProblemDifficulty;
    difficulty_label: string;
    topic_tags: string[];
    time_limit_ms: number;
    memory_limit_kb: number;
    validation_status: ValidationStatus;
    validation_label: string;
    is_published: boolean;
    subtasks_count: number;
    test_cases_count: number;
    total_points: number;
    author_name: string;
    updated_at: string | null;
}

export interface TestCaseItem {
    id: number;
    order_index: number;
    name: string;
    input_size_bytes: number;
    expected_output_size_bytes: number;
    sha256_hash: string;
    sample_input_preview: string | null;
    sample_output_preview: string | null;
}

export interface SubtaskItem {
    id: number;
    order_index: number;
    name: string;
    points: number;
    is_sample: boolean;
    time_limit_ms: number | null;
    memory_limit_kb: number | null;
    test_cases: TestCaseItem[];
}

export interface ValidationCaseReport {
    test_case_id: number;
    name: string;
    verdict: string;
    time_ms: number;
    memory_kb: number;
    status_description: string;
}

export interface ValidationSubtaskReport {
    subtask_id: number;
    name: string;
    points: number;
    is_sample: boolean;
    verdict: string;
    max_time_ms: number;
    max_memory_kb: number;
    cases: ValidationCaseReport[];
}

export interface ValidationReport {
    all_passed: boolean;
    language_name?: string;
    total_cases: number;
    passed_cases: number;
    failed_cases: number;
    max_time_ms?: number;
    max_memory_kb?: number;
    time_limit_ms?: number;
    safety_margin?: number | null;
    compile_output?: string | null;
    error_message?: string | null;
    subtasks: ValidationSubtaskReport[];
}

export interface ProblemDetail {
    id: number;
    slug: string;
    title: string;
    statement_md: string;
    input_format_md: string | null;
    output_format_md: string | null;
    constraints_md: string | null;
    difficulty: ProblemDifficulty;
    difficulty_label: string;
    topic_tags: string[];
    time_limit_ms: number;
    memory_limit_kb: number;
    starter_code: string | null;
    reference_language_id: number | null;
    reference_language_name: string | null;
    reference_code: string | null;
    validation_status: ValidationStatus;
    validation_label: string;
    validation_report: ValidationReport | null;
    last_validated_at: string | null;
    is_published: boolean;
    author_name: string;
    total_points: number;
    subtasks: SubtaskItem[];
}

export interface Paginated<T> {
    data: T[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
    from: number | null;
    to: number | null;
}

export interface SharedPageProps {
    appName: string;
    auth: {
        user: AuthUser | null;
    };
    flash: {
        success: string | null;
        error: string | null;
    };
    [key: string]: unknown;
}

/** One change made in a code editor by the user (not by the page setting its value). */
export interface EditorEdit {
    inserted: string;
    removedLength: number;
    before: string;
    /** True for undo and redo. */
    isHistory: boolean;
}
