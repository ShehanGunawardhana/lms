<x-layouts.public :title="($institution ? $institution->name . ' • ' : '') . __('About Us')">
    <div class="relative overflow-hidden">
        <div class="absolute top-0 left-1/2 -translate-x-1/2 w-full max-w-7xl h-80 bg-gradient-to-b from-brand-100/50 via-accent-50/20 to-transparent pointer-events-none -z-10 blur-3xl"></div>

        <!-- Page Header -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-10 lg:pt-16 lg:pb-14">
            <div class="max-w-3xl space-y-4">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-brand-50 border border-brand-200/80 text-brand-700 text-xs font-semibold">
                    {{ __('About Our Institution') }}
                </span>
                <h1 class="text-3xl sm:text-5xl font-black text-slate-900 tracking-tight leading-tight">
                    {{ $institution ? $institution->name : config('app.name', 'EduPortal Academy') }}
                </h1>
                <p class="text-base sm:text-lg text-slate-600 leading-relaxed">
                    {{ __('We unite early childhood care and structured academic coaching inside one transparent, safety-first campus portal for students, parents, teachers, and operations staff.') }}
                </p>
            </div>
        </section>

        <!-- Mission & Dual-Module Structure -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 p-8 rounded-3xl bg-white border border-slate-200 shadow-xs space-y-5">
                    <h2 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">
                        {{ __('Our Mission & Campus Model') }}
                    </h2>
                    <p class="text-sm text-slate-600 leading-relaxed">
                        {{ __('Whether welcoming young learners into Nursery playgroups or preparing secondary and A/L candidates for examinations, every department shares a single verified student record, attendance trail, and guardian communication channel.') }}
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                        <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200/70">
                            <h3 class="text-sm font-bold text-slate-900">{{ __('Early Childhood & Nursery') }}</h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                {{ __('Parent-managed profiles, authorized pickup registries, encrypted allergy notes, and daily milestone updates from dedicated teachers.') }}
                            </p>
                        </div>
                        <div class="p-4 rounded-2xl bg-brand-50/70 border border-brand-200/70">
                            <h3 class="text-sm font-bold text-slate-900">{{ __('Academic & Tuition Institute') }}</h3>
                            <p class="text-xs text-slate-600 mt-1 leading-relaxed">
                                {{ __('Structured terms and batches, QR gate check-ins, fee-verified study handouts, homework submissions, and timed or live quizzes.') }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Institution Snapshot Card -->
                <div class="p-8 rounded-3xl bg-slate-900 text-slate-200 shadow-lg flex flex-col justify-between space-y-6">
                    <div class="space-y-4">
                        <h2 class="text-lg font-bold text-white">{{ __('Institution Profile') }}</h2>
                        <dl class="space-y-3 text-sm">
                            <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                                <dt class="text-slate-400">{{ __('Campus Name') }}</dt>
                                <dd class="font-semibold text-white text-right">
                                    {{ $institution ? $institution->name : config('app.name', 'EduPortal') }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                                <dt class="text-slate-400">{{ __('Nursery Program') }}</dt>
                                <dd class="font-semibold {{ config('portal.modules.nursery', true) ? 'text-emerald-400' : 'text-slate-500' }}">
                                    {{ config('portal.modules.nursery', true) ? __('Active') : __('Disabled') }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                                <dt class="text-slate-400">{{ __('Institute Program') }}</dt>
                                <dd class="font-semibold {{ config('portal.modules.institute', true) ? 'text-emerald-400' : 'text-slate-500' }}">
                                    {{ config('portal.modules.institute', true) ? __('Active') : __('Disabled') }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-slate-400">{{ __('Timezone') }}</dt>
                                <dd class="font-semibold text-white">
                                    {{ $institution->timezone ?? config('portal.timezone', 'UTC') }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="pt-2 flex flex-col gap-2.5">
                        <a href="{{ route('public.classes') }}" class="w-full text-center px-4 py-2.5 rounded-xl text-xs font-bold text-slate-900 bg-white hover:bg-slate-100 transition-colors">
                            {{ __('Browse Classes & Programs') }}
                        </a>
                        <a href="{{ route('public.apply') }}" class="w-full text-center px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 transition-colors">
                            {{ __('Apply Online') }}
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Core Commitments -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <h3 class="text-sm font-bold text-slate-900">{{ __('Verified Campus Security') }}</h3>
                    <p class="text-xs text-slate-600 mt-2 leading-relaxed">
                        {{ __('Role-scoped access control, mandatory two-factor authentication for administrative staff, and tamper-evident audit trails protect every student and family account.') }}
                    </p>
                </div>
                <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <h3 class="text-sm font-bold text-slate-900">{{ __('Real-Time Operations') }}</h3>
                    <p class="text-xs text-slate-600 mt-2 leading-relaxed">
                        {{ __('Dedicated attendance and printing counter stations keep classroom check-ins fast while automatically linking fee verification, receipts, and handout quotas.') }}
                    </p>
                </div>
                <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-xs">
                    <h3 class="text-sm font-bold text-slate-900">{{ __('Direct Family Partnership') }}</h3>
                    <p class="text-xs text-slate-600 mt-2 leading-relaxed">
                        {{ __('Parents stay informed with class announcements, progress summaries, fee receipts, and moderated 1:1 teacher messaging.') }}
                    </p>
                </div>
            </div>
        </section>
    </div>
</x-layouts.public>
