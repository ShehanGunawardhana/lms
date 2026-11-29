<div class="py-10 px-4 sm:px-6 lg:px-8 max-w-5xl mx-auto">
    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-500 mb-6">
        <a href="{{ url('/') }}" class="hover:text-brand-600 transition-colors">{{ __('Home') }}</a>
        <span>/</span>
        <a href="{{ route('public.classes') }}" class="hover:text-brand-600 transition-colors">{{ __('Classes') }}</a>
        <span>/</span>
        <span class="text-brand-600">{{ __('Online Application') }}</span>
    </nav>

    @if ($submitted && $submittedApplication)
        {{-- SUCCESS CONFIRMATION STATE --}}
        <div class="bg-white rounded-3xl border border-slate-200 p-8 sm:p-12 shadow-sm text-center space-y-8 animate-fade-in">
            <div class="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-3xl flex items-center justify-center mx-auto text-4xl shadow-inner shadow-emerald-500/20 animate-bounce">
                ✓
            </div>

            <div class="space-y-3 max-w-xl mx-auto">
                <h1 class="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight">
                    {{ __('Application Submitted Successfully!') }}
                </h1>
                <p class="text-base text-slate-600">
                    {{ __('Thank you, :name. Your admission request has been recorded and dispatched to the class lecturer.', ['name' => $submittedApplication->student_full_name]) }}
                </p>
            </div>

            {{-- Application Reference Summary Card --}}
            <div class="max-w-lg mx-auto bg-slate-50 rounded-2xl border border-slate-200 p-6 text-left space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <span class="text-xs font-bold uppercase text-slate-400 tracking-wider">{{ __('Application Reference') }}</span>
                    <span class="font-mono font-black text-brand-600 text-base">{{ $submittedApplication->application_number }}</span>
                </div>

                <div class="space-y-2 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">{{ __('Class / Program:') }}</span>
                        <strong class="text-slate-900 font-semibold">{{ $submittedApplication->schoolClass?->title }}</strong>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">{{ __('Lecturer:') }}</span>
                        <span class="text-slate-800">{{ $submittedApplication->schoolClass?->teacher?->name ?? __('Academic Office') }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">{{ __('Class Fee:') }}</span>
                        <span class="text-slate-800 font-medium">LKR {{ number_format((float) ($submittedApplication->schoolClass?->fee_amount ?? 0), 2) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">{{ __('Guardian:') }}</span>
                        <span class="text-slate-800">{{ $submittedApplication->guardian_name }} ({{ $submittedApplication->guardian_phone }})</span>
                    </div>
                </div>
            </div>

            {{-- What Happens Next Pipeline (§5.3) --}}
            <div class="max-w-2xl mx-auto text-left pt-6 border-t border-slate-100">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4 text-center">
                    {{ __('Admission Process Steps') }}
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                    <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 space-y-1">
                        <span class="font-bold text-amber-800 block">1. {{ __('Lecturer Review') }}</span>
                        <p class="text-amber-700 leading-relaxed">{{ __('The assigned lecturer inspects student requirements and approves the request.') }}</p>
                    </div>
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                        <span class="font-bold text-slate-700 block">2. {{ __('Super Admin ID & QR') }}</span>
                        <p class="text-slate-500 leading-relaxed">{{ __('Office generates unique Student ID, printable ID card and attendance QR token.') }}</p>
                    </div>
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-1">
                        <span class="font-bold text-slate-700 block">3. {{ __('Active Enrolment') }}</span>
                        <p class="text-slate-500 leading-relaxed">{{ __('Pay tuition slip or free-card grant to unlock coursework materials.') }}</p>
                    </div>
                </div>
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center justify-center gap-4 pt-4">
                <button
                    type="button"
                    wire:click="startNewApplication"
                    class="px-6 py-3 bg-brand-600 hover:bg-brand-700 text-white font-bold rounded-2xl shadow-sm transition-colors text-sm"
                >
                    {{ __('Submit Another Application') }}
                </button>
                <a
                    href="{{ route('public.classes') }}"
                    class="px-6 py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-2xl transition-colors text-sm"
                >
                    {{ __('Browse All Classes') }}
                </a>
            </div>
        </div>
    @else
        {{-- APPLICATION FORM STATE --}}
        <div class="space-y-8">
            {{-- Hero Title --}}
            <div class="bg-gradient-to-r from-brand-600 to-indigo-700 rounded-3xl p-8 sm:p-10 text-white shadow-md">
                <div class="max-w-3xl space-y-3">
                    <span class="px-3 py-1 rounded-full text-xs font-bold bg-white/20 uppercase tracking-wider backdrop-blur-xs">
                        🎓 {{ __('Direct Admission Application') }}
                    </span>
                    <h1 class="text-3xl sm:text-4xl font-black tracking-tight">
                        {{ __('Apply for Class Admission') }}
                    </h1>
                    <p class="text-base text-white/90 leading-relaxed font-normal">
                        {{ __('Join our institution programs. Complete your student and guardian details below to apply directly to our distinguished lecturers.') }}
                    </p>
                </div>
            </div>

            <form wire:submit.prevent="submit" class="space-y-8">
                {{-- STEP 1: CLASS SELECTION --}}
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 space-y-6 shadow-xs">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                        <div class="flex items-center gap-3">
                            <span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 font-black text-sm flex items-center justify-center">
                                1
                            </span>
                            <div>
                                <h3 class="text-lg font-bold text-slate-900">{{ __('Select Class & Program') }}</h3>
                                <p class="text-xs text-slate-500">{{ __('Choose the academic class you wish to enroll in') }}</p>
                            </div>
                        </div>
                    </div>

                    @if ($selectedClass)
                        {{-- Selected Class Showcase --}}
                        <div class="p-5 rounded-2xl bg-brand-50/50 border border-brand-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div class="space-y-1.5">
                                <span class="px-2.5 py-0.5 rounded-full text-2xs font-extrabold uppercase tracking-wider bg-brand-100 text-brand-800">
                                    {{ $selectedClass->subject ?: __('General Course') }}
                                </span>
                                <h4 class="text-xl font-black text-slate-900">{{ $selectedClass->title }}</h4>
                                <div class="flex flex-wrap items-center gap-4 text-xs text-slate-600">
                                    <span>👨‍🏫 {{ $selectedClass->teacher?->name ?? __('Staff Faculty') }}</span>
                                    <span>•</span>
                                    <span>💰 LKR {{ number_format((float) $selectedClass->fee_amount, 2) }}</span>
                                    @if ($selectedClass->room)
                                        <span>•</span>
                                        <span>📍 {{ $selectedClass->room }}</span>
                                    @endif
                                </div>
                            </div>

                            <button
                                type="button"
                                wire:click="$set('selectedClassId', null)"
                                class="px-3.5 py-1.5 rounded-xl bg-white hover:bg-slate-100 text-xs font-bold text-slate-700 border border-slate-300 transition-colors self-start sm:self-center"
                            >
                                {{ __('Change Class') }}
                            </button>
                        </div>
                    @else
                        {{-- Class Picker Dropdown / Grid --}}
                        <div class="space-y-3">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Choose Active Class *') }}
                            </label>
                            <select
                                wire:model.live="selectedClassId"
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            >
                                <option value="">-- {{ __('Select a Class from Catalog') }} --</option>
                                @foreach ($availableClasses as $c)
                                    <option value="{{ $c->id }}">
                                        {{ $c->title }} ({{ $c->subject }}) - {{ $c->teacher?->name ?? __('Faculty') }} - LKR {{ number_format((float) $c->fee_amount, 2) }}
                                    </option>
                                @endforeach
                            </select>
                            @error('selectedClassId')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                </div>

                {{-- STEP 2: STUDENT DETAILS --}}
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 space-y-6 shadow-xs">
                    <div class="flex items-center gap-3 border-b border-slate-100 pb-4">
                        <span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 font-black text-sm flex items-center justify-center">
                            2
                        </span>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">{{ __('Student / Applicant Information') }}</h3>
                            <p class="text-xs text-slate-500">{{ __('Details of the learner enrolling in this class') }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        {{-- First Name --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Student First Name *') }}
                            </label>
                            <input
                                type="text"
                                wire:model="student_first_name"
                                placeholder="{{ __('e.g. Kasun') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('student_first_name')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Last Name --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Student Last Name *') }}
                            </label>
                            <input
                                type="text"
                                wire:model="student_last_name"
                                placeholder="{{ __('e.g. Perera') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('student_last_name')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Student Email --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Student Email') }}
                            </label>
                            <input
                                type="email"
                                wire:model="student_email"
                                placeholder="{{ __('student@example.com') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('student_email')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Student Phone --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Student Phone') }}
                            </label>
                            <input
                                type="text"
                                wire:model="student_phone"
                                placeholder="{{ __('07X XXXXXXX') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('student_phone')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Date of Birth --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Date of Birth') }}
                            </label>
                            <input
                                type="date"
                                wire:model="student_dob"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('student_dob')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Gender --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Gender') }}
                            </label>
                            <select
                                wire:model="student_gender"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            >
                                <option value="">-- {{ __('Select Gender') }} --</option>
                                <option value="male">{{ __('Male') }}</option>
                                <option value="female">{{ __('Female') }}</option>
                                <option value="other">{{ __('Other') }}</option>
                            </select>
                            @error('student_gender')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Previous School --}}
                        <div class="space-y-1.5 sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Current or Previous School / College') }}
                            </label>
                            <input
                                type="text"
                                wire:model="previous_school"
                                placeholder="{{ __('e.g. Royal College / Colombo International') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('previous_school')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Address --}}
                        <div class="space-y-1.5 sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Residential Address') }}
                            </label>
                            <textarea
                                wire:model="student_address"
                                rows="2"
                                placeholder="{{ __('Street, City, Postal Code') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            ></textarea>
                            @error('student_address')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                {{-- STEP 3: GUARDIAN / PARENT DETAILS (§5.3) --}}
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 space-y-6 shadow-xs">
                    <div class="flex items-center gap-3 border-b border-slate-100 pb-4">
                        <span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 font-black text-sm flex items-center justify-center">
                            3
                        </span>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">{{ __('Parent / Guardian Details') }}</h3>
                            <p class="text-xs text-slate-500">{{ __('Primary guardian responsible for student communication and tuition') }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        {{-- Guardian Name --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Guardian Full Name *') }}
                            </label>
                            <input
                                type="text"
                                wire:model="guardian_name"
                                placeholder="{{ __('e.g. Nimal Perera') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('guardian_name')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Relationship --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Relationship to Student *') }}
                            </label>
                            <select
                                wire:model="guardian_relationship"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            >
                                <option value="father">{{ __('Father') }}</option>
                                <option value="mother">{{ __('Mother') }}</option>
                                <option value="parent">{{ __('Parent') }}</option>
                                <option value="legal_guardian">{{ __('Legal Guardian') }}</option>
                                <option value="self">{{ __('Self (Adult Student)') }}</option>
                                <option value="relative">{{ __('Other Relative') }}</option>
                            </select>
                            @error('guardian_relationship')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Guardian Phone --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Guardian Primary Phone *') }}
                            </label>
                            <input
                                type="text"
                                wire:model="guardian_phone"
                                placeholder="{{ __('07X XXXXXXX') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('guardian_phone')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Guardian Email --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Guardian Email') }}
                            </label>
                            <input
                                type="email"
                                wire:model="guardian_email"
                                placeholder="{{ __('guardian@example.com') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('guardian_email')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Guardian Address --}}
                        <div class="space-y-1.5 sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Guardian Address') }}
                            </label>
                            <input
                                type="text"
                                wire:model="guardian_address"
                                placeholder="{{ __('Leave blank if same as student residential address') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                            @error('guardian_address')
                                <p class="text-xs text-rose-600 font-semibold">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                {{-- STEP 4: EMERGENCY, MEDICAL & NOTES (OPTIONAL) --}}
                <div class="bg-white rounded-3xl border border-slate-200 p-6 sm:p-8 space-y-6 shadow-xs">
                    <div class="flex items-center gap-3 border-b border-slate-100 pb-4">
                        <span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 font-black text-sm flex items-center justify-center">
                            4
                        </span>
                        <div>
                            <h3 class="text-lg font-bold text-slate-900">{{ __('Emergency Contact & Additional Notes') }}</h3>
                            <p class="text-xs text-slate-500">{{ __('Optional details to assist faculty and emergency response') }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        {{-- Emergency Contact Name --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Secondary Emergency Contact Name') }}
                            </label>
                            <input
                                type="text"
                                wire:model="emergency_contact_name"
                                placeholder="{{ __('e.g. Auntie / Uncle Name') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                        </div>

                        {{-- Emergency Phone --}}
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Emergency Contact Phone') }}
                            </label>
                            <input
                                type="text"
                                wire:model="emergency_contact_phone"
                                placeholder="{{ __('07X XXXXXXX') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            />
                        </div>

                        {{-- Medical Notes --}}
                        <div class="space-y-1.5 sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Medical Considerations or Special Learning Needs') }}
                            </label>
                            <textarea
                                wire:model="medical_notes"
                                rows="2"
                                placeholder="{{ __('Any allergies, asthma, vision requirements, or learning considerations...') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            ></textarea>
                        </div>

                        {{-- Applicant Statement / Notes --}}
                        <div class="space-y-1.5 sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                {{ __('Applicant Note / Message for Lecturer') }}
                            </label>
                            <textarea
                                wire:model="notes"
                                rows="3"
                                placeholder="{{ __('Tell the lecturer about your learning goals or ask any questions regarding the syllabus...') }}"
                                class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-2xl text-sm text-slate-900 focus:ring-2 focus:ring-brand-500 focus:outline-hidden"
                            ></textarea>
                        </div>
                    </div>
                </div>

                {{-- Submit Action Bar --}}
                <div class="bg-white rounded-3xl border border-slate-200 p-6 flex flex-col sm:flex-row items-center justify-between gap-4 shadow-xs">
                    <div class="text-xs text-slate-500">
                        {{ __('By submitting, you agree to our academic institution guidelines and admission terms.') }}
                    </div>

                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="w-full sm:w-auto px-8 py-3.5 bg-brand-600 hover:bg-brand-700 text-white font-extrabold text-sm rounded-2xl shadow-md shadow-brand-500/20 transition-all flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                    >
                        <span wire:loading.remove>{{ __('Submit Admission Application') }} &rarr;</span>
                        <span wire:loading class="inline-flex items-center gap-2">
                            <svg class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                            </svg>
                            {{ __('Submitting...') }}
                        </span>
                    </button>
                </div>
            </form>
        </div>
    @endif
</div>
