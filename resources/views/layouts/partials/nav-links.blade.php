<div class="space-y-1">
    <!-- Main Dashboard -->
    <a href="{{ Route::has('dashboard') ? route('dashboard') : url('/dashboard') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('dashboard') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('dashboard') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
        </svg>
        <span>{{ __('Dashboard') }}</span>
    </a>

    @hasrole('student')
        <a href="{{ route('student.dashboard') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('student/dashboard*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('student/dashboard*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/>
            </svg>
            <span>{{ __('Student Portal') }}</span>
        </a>

        <a href="{{ route('student.profile') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('student/profile*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('student/profile*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            <span>{{ __('My Profile & ID Card') }}</span>
        </a>
    @endhasrole

    @hasanyrole('student|parent')
        <a href="{{ route('student.materials.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('student/materials*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('student/materials*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
            </svg>
            <span>{{ __('Lecture Materials') }}</span>
        </a>

        <a href="{{ route('student.fees') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('student/fees*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('student/fees*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span>{{ __('My Fees & Payment Slips') }}</span>
        </a>
    @endhasanyrole

    <!-- Academic Section -->
    <div class="pt-4 pb-1">
        <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Academics') }}</p>
    </div>

    @hasanyrole('super_admin|admin')
        <a href="{{ route('admin.academics') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/academics*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/academics*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <span>{{ __('Years, Terms & Batches') }}</span>
        </a>
    @endhasanyrole

    @hasanyrole('super_admin|admin')
        <a href="{{ route('admin.classes') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/classes*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/classes*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
            </svg>
            <span>{{ __('Classes & Groups') }}</span>
        </a>
    @else
        <a href="{{ route('public.classes') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('classes*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('classes*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
            </svg>
            <span>{{ __('Classes & Groups') }}</span>
        </a>
    @endhasanyrole

    @php
        $navUser = auth()->user();
        $isAdminOrSuper = $navUser?->hasAnyRole(['super_admin', 'admin']) ?? false;
        $isTeacherOnly = ($navUser?->hasRole('teacher') ?? false) && ! $isAdminOrSuper;
        $isNurseryOnlyTeacher = $isTeacherOnly && ($navUser?->isNurseryOnlyTeacher() ?? false);
        $isInstituteOnlyTeacher = $isTeacherOnly && ($navUser?->isInstituteOnlyTeacher() ?? false);
        $showNurseryActivitiesLink = $navUser !== null && (
            $isAdminOrSuper
            || $navUser->hasRole('parent')
            || ($isTeacherOnly && ! $isInstituteOnlyTeacher)
        );
        $showTeacherInstituteLinks = $isAdminOrSuper || ($isTeacherOnly && ! $isNurseryOnlyTeacher);
        $showAssignmentsLink = $showTeacherInstituteLinks || ($navUser?->hasRole('student') ?? false);
        $showStudentQuizzesLink = $navUser?->hasAnyRole(['student', 'parent']) ?? false;
    @endphp

    <!-- Nursery Section (Module Toggled) -->
    @if (config('portal.modules.nursery', true) && $showNurseryActivitiesLink)
        @php
            $activitiesRoute = $navUser->hasRole(\App\Enums\RoleName::Parent->value)
                ? (Route::has('parent.activities') ? route('parent.activities') : url('/parent/activities'))
                : (Route::has('teacher.activities') ? route('teacher.activities') : url('/teacher/activities'));
        @endphp
        <a href="{{ $activitiesRoute }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ (request()->is('activities*') || request()->is('teacher/activities*') || request()->is('parent/activities*')) ? 'bg-amber-600 text-white shadow-md shadow-amber-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ (request()->is('activities*') || request()->is('teacher/activities*') || request()->is('parent/activities*')) ? 'text-white' : 'text-amber-400 group-hover:text-amber-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span>{{ __('Nursery Activities') }}</span>
            <span class="ml-auto text-[10px] font-bold bg-amber-500/20 text-amber-300 px-1.5 py-0.5 rounded">{{ __('Nursery') }}</span>
        </a>

        @if ($navUser->hasRole(\App\Enums\RoleName::Parent->value))
            <a href="{{ route('parent.progress') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('parent/progress*') ? 'bg-amber-600 text-white shadow-md shadow-amber-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('parent/progress*') ? 'text-white' : 'text-amber-400 group-hover:text-amber-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                <span>{{ __('Child Progress & Awards') }}</span>
            </a>

            <a href="{{ route('parent.safety') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('parent/safety*') ? 'bg-amber-600 text-white shadow-md shadow-amber-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('parent/safety*') ? 'text-white' : 'text-amber-400 group-hover:text-amber-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                </svg>
                <span>{{ __('Health & Safety') }}</span>
            </a>
        @endif
    @endif

    <!-- Assignments & Quizzes -->
    @if ($showAssignmentsLink)
        @php
            $assignmentsRoute = $navUser?->hasRole(\App\Enums\RoleName::Student->value)
                ? (Route::has('student.assignments') ? route('student.assignments') : url('/assignments'))
                : (Route::has('teacher.assignments') ? route('teacher.assignments') : url('/assignments'));
        @endphp
        <a href="{{ $assignmentsRoute }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ (request()->is('assignments*') || request()->is('teacher/assignments*') || request()->is('student/assignments*')) ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ (request()->is('assignments*') || request()->is('teacher/assignments*') || request()->is('student/assignments*')) ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span>{{ __('Assignments') }}</span>
        </a>
    @endif

    @if ($showStudentQuizzesLink)
        <a href="{{ Route::has('quizzes.index') ? route('quizzes.index') : url('/quizzes') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('quizzes*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('quizzes*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span>{{ __('Quizzes & Papers') }}</span>
        </a>
    @endif

    @hasrole('student')
        <a href="{{ route('student.live-quiz') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('student/live-quiz*') ? 'bg-amber-600 text-white shadow-md shadow-amber-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('student/live-quiz*') ? 'text-white' : 'text-amber-400 group-hover:text-amber-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
            </svg>
            <span>{{ __('Live Class Quiz') }}</span>
        </a>
    @endhasrole

    @hasanyrole('super_admin|admin|teacher')
        <a href="{{ route('teacher.quizzes.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('teacher/quizzes*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('teacher/quizzes*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
            </svg>
            <span>{{ __('Quiz Builder') }}</span>
        </a>

        <a href="{{ route('teacher.questions.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('teacher/question-bank*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('teacher/question-bank*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
            </svg>
            <span>{{ __('Question Bank') }}</span>
        </a>

        <a href="{{ route('teacher.applications.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('teacher/applications*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('teacher/applications*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span>{{ __('Class Applications') }}</span>
        </a>

        @if ($showTeacherInstituteLinks)
            <a href="{{ route('teacher.materials.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('teacher/materials*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('teacher/materials*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                </svg>
                <span>{{ __('Lecture Materials') }}</span>
            </a>
        @endif
    @endhasanyrole

    <!-- Operations Section (Institute Module) -->
    @if (config('portal.modules.institute', true))
        <div class="pt-4 pb-1">
            <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Operations') }}</p>
        </div>

        @hasanyrole('super_admin|admin|attendance_marshal')
            <a href="{{ route('station.attendance') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('station/attendance*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('station/attendance*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                </svg>
                <span>{{ __('Attendance Station') }}</span>
            </a>

            <a href="{{ route('attendance.dashboard') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('attendance*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('attendance*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>{{ __('Scan Logs & Check-ins') }}</span>
            </a>
        @endhasanyrole

        @hasanyrole('super_admin|admin')
            <a href="{{ route('admin.attendance.manual') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/attendance/manual*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/attendance/manual*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                <span>{{ __('Manual Attendance') }}</span>
            </a>
        @endhasanyrole

        @hasanyrole('super_admin|admin|attendance_marshal|teacher')
            <a href="{{ route('admin.attendance.reports') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/attendance/reports*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/attendance/reports*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>{{ __('Attendance Reports') }}</span>
            </a>
        @endhasanyrole

        @hasanyrole('super_admin|admin|cashier')
            <a href="{{ route('finance.payments') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ (request()->is('finance/payments*') || request()->is('cashier*')) ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ (request()->is('finance/payments*') || request()->is('cashier*')) ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>{{ __('Fee Verification Queue') }}</span>
            </a>

            <a href="{{ route('finance.unpaid') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('finance/unpaid*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('finance/unpaid*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span>{{ __('Unpaid List & Reminders') }}</span>
            </a>

            <a href="{{ route('finance.discounts') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('finance/discounts*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('finance/discounts*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                </svg>
                <span>{{ __('Discounts & Concessions') }}</span>
            </a>

            <a href="{{ route('finance.reports') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('finance/reports*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('finance/reports*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                <span>{{ __('Monthly Collection Report') }}</span>
            </a>
        @endhasanyrole

        @hasanyrole('super_admin|admin|printing_staff')
            <a href="{{ route('station.printing') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ (request()->is('station/printing*') || request()->is('printing*')) ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ (request()->is('station/printing*') || request()->is('printing*')) ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>{{ __('Print Counter') }}</span>
            </a>

            <a href="{{ route('admin.printing.reports') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/printing/reports*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/printing/reports*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>{{ __('Daily Print Report') }}</span>
            </a>
        @endhasanyrole

        @hasanyrole('super_admin|admin')
            <a href="{{ route('admin.reprints.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/reprints*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/reprints*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                <span>{{ __('Reprint Approvals') }}</span>
            </a>
        @endhasanyrole
    @endif

    <!-- Communication -->
    <div class="pt-4 pb-1">
        <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Communication') }}</p>
    </div>

    @php
        $portalUnreadCount = auth()->user() ? auth()->user()->unreadNotifications()->count() : 0;
    @endphp
    <a href="{{ route('notifications.index') }}" class="group flex items-center justify-between px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('notifications*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <span class="flex items-center">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('notifications*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <span>{{ __('Notification Centre') }}</span>
        </span>
        @if ($portalUnreadCount > 0)
            <span class="ml-2 inline-flex items-center justify-center rounded-full bg-rose-500 px-2 py-0.5 text-[11px] font-bold text-white">
                {{ $portalUnreadCount > 99 ? '99+' : $portalUnreadCount }}
            </span>
        @endif
    </a>

    <a href="{{ route('announcements.index') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('announcements*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('announcements*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/>
        </svg>
        <span>{{ __('Announcements') }}</span>
    </a>

    @hasanyrole('super_admin|admin|teacher')
        <a href="{{ route('admin.announcements') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/announcements*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/announcements*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
            </svg>
            <span>{{ __('Manage Announcements') }}</span>
        </a>
    @endhasanyrole

    @hasanyrole('teacher|parent|student')
        @php
            $chatUnreadCount = auth()->user() ? app(\App\Services\ChatThreadService::class)->getUnreadCountForUser(auth()->user()) : 0;
        @endphp
        <a href="{{ route('chat.index') }}" class="group flex items-center justify-between px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('chat*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <span class="flex items-center">
                <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('chat*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                </svg>
                <span>{{ __('Private Chat') }}</span>
            </span>
            @if ($chatUnreadCount > 0)
                <span class="ml-2 inline-flex items-center justify-center rounded-full bg-rose-500 px-2 py-0.5 text-[11px] font-bold text-white">
                    {{ $chatUnreadCount > 99 ? '99+' : $chatUnreadCount }}
                </span>
            @endif
        </a>
    @endhasanyrole

    <!-- Admin Tools -->
    <div class="pt-4 pb-1">
        <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">{{ __('Administration') }}</p>
    </div>

    <a href="{{ Route::has('admin.students') ? route('admin.students') : url('/admin/students') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/students*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/students*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/>
        </svg>
        <span>{{ __('Student Registry & IDs') }}</span>
    </a>

    <a href="{{ Route::has('admin.free-cards.index') ? route('admin.free-cards.index') : url('/admin/free-cards') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/free-cards*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/free-cards*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
        </svg>
        <span>{{ __('Free Cards (§5.4)') }}</span>
    </a>

    <a href="{{ Route::has('admin.users') ? route('admin.users') : url('/admin/users') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/users*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/users*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
        </svg>
        <span>{{ __('Users & Students') }}</span>
    </a>

    @can('reports.view')
        <a href="{{ route('admin.reports') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/reports*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/reports*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span>{{ __('Reports & Exports') }}</span>
        </a>
    @endcan

    @role('super_admin|admin')
        <a href="{{ route('admin.bulk-csv') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/bulk-data*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/bulk-data*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
            </svg>
            <span>{{ __('Bulk CSV Import/Export') }}</span>
        </a>

        <a href="{{ route('admin.backups') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/backups*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/backups*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4"/>
            </svg>
            <span>{{ __('Backups & Health') }}</span>
        </a>

        <a href="{{ route('admin.privacy') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/privacy*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/privacy*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4"/>
            </svg>
            <span>{{ __('Data Privacy & Exports') }}</span>
        </a>
    @endrole

    @can('audit.view')
        <a href="{{ route('admin.audit') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/audit*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/audit*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span>{{ __('Audit Log') }}</span>
        </a>
    @endcan

    @can('chat.audit')
        <a href="{{ route('admin.chat-audit') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/chat-audit*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/chat-audit*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
            </svg>
            <span>{{ __('Chat Audit & Reports') }}</span>
        </a>
    @endcan

    @can('settings.manage')
        <a href="{{ route('admin.notification-templates') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/notification-templates*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
            <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/notification-templates*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
            </svg>
            <span>{{ __('Notification Templates') }}</span>
        </a>
    @endcan

    <a href="{{ Route::has('admin.settings') ? route('admin.settings') : url('/admin/settings') }}" class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-150 {{ request()->is('admin/settings*') ? 'bg-brand-600 text-white shadow-md shadow-brand-600/30' : 'text-slate-300 hover:text-white hover:bg-slate-800' }}">
        <svg class="mr-3 shrink-0 h-5 w-5 {{ request()->is('admin/settings*') ? 'text-white' : 'text-slate-400 group-hover:text-white' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span>{{ __('Portal Settings') }}</span>
    </a>
</div>
