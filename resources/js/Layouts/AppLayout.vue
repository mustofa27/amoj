<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarClock,
    Code2,
    GraduationCap,
    LayoutDashboard,
    LogOut,
    Menu,
    ShieldCheck,
    Terminal,
    X,
} from 'lucide-vue-next';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import type { SharedPageProps } from '@/types';

const page = usePage<SharedPageProps>();
const user = computed(() => page.props.auth.user);
const flash = computed(() => page.props.flash);
const mobileMenuOpen = ref(false);

const roleBadgeClasses = computed(() => {
    switch (user.value?.role) {
        case 'lecturer':
            return 'bg-indigo-500/15 text-indigo-300 ring-indigo-500/30';
        case 'ta':
            return 'bg-amber-500/15 text-amber-300 ring-amber-500/30';
        default:
            return 'bg-emerald-500/15 text-emerald-300 ring-emerald-500/30';
    }
});

function logout(): void {
    mobileMenuOpen.value = false;
    router.post(route('logout'));
}
</script>

<template>
    <div class="min-h-screen bg-slate-950 text-slate-100">
        <header class="sticky top-0 z-30 border-b border-slate-800/80 bg-slate-950/95 backdrop-blur">
            <div class="mx-auto flex h-15 max-w-7xl items-center justify-between px-4 sm:h-16 sm:px-6 lg:px-8">
                <div class="flex items-center gap-6 lg:gap-8">
                    <Link :href="route('dashboard')" class="flex items-center gap-2.5">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-600/20 text-indigo-400 ring-1 ring-indigo-500/40">
                            <Terminal class="h-5 w-5" />
                        </div>
                        <div class="leading-tight">
                            <span class="block text-sm font-semibold tracking-wide text-white">AMOJ</span>
                            <span class="hidden text-[11px] text-slate-400 sm:block">Informatics Lab & Exam Judge</span>
                        </div>
                    </Link>

                    <nav class="hidden items-center gap-1 md:flex">
                        <Link
                            :href="route('dashboard')"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="route().current('dashboard') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-900 hover:text-slate-200'"
                        >
                            <LayoutDashboard class="h-4 w-4" />
                            Dashboard
                        </Link>

                        <Link
                            v-if="user?.role === 'student'"
                            :href="route('student.sessions.index')"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="route().current('student.*') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-900 hover:text-slate-200'"
                        >
                            <CalendarClock class="h-4 w-4" />
                            My Labs & Exams
                        </Link>

                        <Link
                            v-if="user?.is_staff"
                            :href="route('staff.classes.index')"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="route().current('staff.classes.*') || route().current('staff.sessions.*') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-900 hover:text-slate-200'"
                        >
                            <GraduationCap class="h-4 w-4" />
                            Classes
                        </Link>

                        <Link
                            v-if="user?.is_staff"
                            :href="route('staff.problems.index')"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="route().current('staff.problems.*') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-900 hover:text-slate-200'"
                        >
                            <BookOpen class="h-4 w-4" />
                            Problem Bank
                        </Link>

                        <Link
                            v-if="user?.role === 'lecturer'"
                            :href="route('admin.languages.index')"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="route().current('admin.languages.*') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-900 hover:text-slate-200'"
                        >
                            <Code2 class="h-4 w-4" />
                            Languages
                        </Link>

                        <Link
                            :href="route('playground.index')"
                            class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="route().current('playground.*') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-900 hover:text-slate-200'"
                        >
                            <Terminal class="h-4 w-4" />
                            Playground
                        </Link>
                    </nav>
                </div>

                <div v-if="user" class="flex items-center gap-2 sm:gap-4">
                    <div class="hidden text-right sm:block">
                        <div class="flex items-center justify-end gap-2">
                            <span class="text-sm font-medium text-white">{{ user.name }}</span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset"
                                :class="roleBadgeClasses"
                            >
                                <ShieldCheck v-if="user.is_staff" class="h-3 w-3" />
                                {{ user.role_label }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-400">
                            {{ user.nim ? `NIM ${user.nim} · ` : '' }}{{ user.email }}
                        </p>
                    </div>

                    <ThemeToggle show-label class="hidden md:inline-flex" />

                    <button
                        type="button"
                        class="hidden items-center gap-1.5 rounded-lg border border-slate-800 bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-300 transition hover:border-slate-700 hover:bg-slate-800 hover:text-white md:inline-flex"
                        @click="logout"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                        Sign out
                    </button>

                    <!-- Mobile theme toggle & menu toggle -->
                    <ThemeToggle compact class="md:hidden" />

                    <button
                        type="button"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-slate-800 bg-slate-900 text-slate-200 transition hover:bg-slate-800 md:hidden"
                        aria-label="Toggle navigation menu"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                    >
                        <X v-if="mobileMenuOpen" class="h-5 w-5" />
                        <Menu v-else class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <!-- Mobile Dropdown Drawer -->
            <div v-if="mobileMenuOpen && user" class="border-t border-slate-800 bg-slate-950 px-4 py-4 md:hidden">
                <div class="mb-3 rounded-xl border border-slate-800 bg-slate-900/70 p-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="truncate text-sm font-semibold text-white">{{ user.name }}</span>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset"
                            :class="roleBadgeClasses"
                        >
                            {{ user.role_label }}
                        </span>
                    </div>
                    <p class="mt-0.5 truncate text-xs text-slate-400">
                        {{ user.nim ? `NIM ${user.nim} · ` : '' }}{{ user.email }}
                    </p>
                </div>

                <nav class="space-y-1">
                    <Link
                        :href="route('dashboard')"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition"
                        :class="route().current('dashboard') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-900'"
                        @click="mobileMenuOpen = false"
                    >
                        <LayoutDashboard class="h-4 w-4 text-indigo-400" />
                        Dashboard
                    </Link>

                    <Link
                        v-if="user.role === 'student'"
                        :href="route('student.sessions.index')"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition"
                        :class="route().current('student.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-900'"
                        @click="mobileMenuOpen = false"
                    >
                        <CalendarClock class="h-4 w-4 text-indigo-400" />
                        My Labs & Exams
                    </Link>

                    <Link
                        v-if="user.is_staff"
                        :href="route('staff.classes.index')"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition"
                        :class="route().current('staff.classes.*') || route().current('staff.sessions.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-900'"
                        @click="mobileMenuOpen = false"
                    >
                        <GraduationCap class="h-4 w-4 text-indigo-400" />
                        Classes
                    </Link>

                    <Link
                        v-if="user.is_staff"
                        :href="route('staff.problems.index')"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition"
                        :class="route().current('staff.problems.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-900'"
                        @click="mobileMenuOpen = false"
                    >
                        <BookOpen class="h-4 w-4 text-indigo-400" />
                        Problem Bank
                    </Link>

                    <Link
                        v-if="user.role === 'lecturer'"
                        :href="route('admin.languages.index')"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition"
                        :class="route().current('admin.languages.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-900'"
                        @click="mobileMenuOpen = false"
                    >
                        <Code2 class="h-4 w-4 text-indigo-400" />
                        Languages
                    </Link>

                    <Link
                        :href="route('playground.index')"
                        class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition"
                        :class="route().current('playground.*') ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-900'"
                        @click="mobileMenuOpen = false"
                    >
                        <Terminal class="h-4 w-4 text-emerald-400" />
                        Code Playground
                    </Link>

                    <button
                        type="button"
                        class="mt-2 flex w-full items-center gap-3 rounded-lg border border-slate-800 bg-slate-900/70 px-3 py-2.5 text-sm font-medium text-rose-300 transition hover:bg-slate-800"
                        @click="logout"
                    >
                        <LogOut class="h-4 w-4" />
                        Sign out
                    </button>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
            <div
                v-if="flash.success"
                class="mb-5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-200"
            >
                {{ flash.success }}
            </div>

            <div
                v-if="flash.error"
                class="mb-5 rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-200"
            >
                {{ flash.error }}
            </div>

            <slot />
        </main>
    </div>
</template>
