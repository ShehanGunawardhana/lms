<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Lecture Materials') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Publish files, external links, and lecture notes per class, session, and billing month.') }}
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreateModal"
            class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2 transition"
        >
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            <span>{{ __('Publish Material') }}</span>
        </button>
    </div>

    {{-- Flash Notifications --}}
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">
            {{ session('error') }}
        </div>
    @endif

    {{-- KPI Strip --}}
    @php($stats = $this->kpiStats)
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">{{ __('Total Materials') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['total'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-amber-600">{{ __('Paid Only') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['paid_only'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-600">{{ __('Free Preview') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['preview'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ __('Printable') }}</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $stats['printable'] }}</p>
        </div>
    </div>

    {{-- Filters --}}
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div class="lg:col-span-2">
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Title or description...') }}"
                    class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Class') }}</label>
                <select wire:model.live="classFilter" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                    <option value="all">{{ __('All Classes') }}</option>
                    @foreach ($this->availableClasses as $schoolClass)
                        <option value="{{ $schoolClass->id }}">{{ $schoolClass->title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Session') }}</label>
                <select wire:model.live="sessionFilter" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                    <option value="all">{{ __('All Sessions') }}</option>
                    <option value="class_level">{{ __('Class-Level Only') }}</option>
                    @foreach ($this->filterSessions as $sessionOption)
                        <option value="{{ $sessionOption->id }}">
                            {{ $sessionOption->date->format('Y-m-d') }}{{ $sessionOption->title ? ' - '.$sessionOption->title : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Month') }}</label>
                <input
                    type="month"
                    wire:model.live="monthFilter"
                    class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">{{ __('Type & Visibility') }}</label>
                <div class="flex gap-2">
                    <select wire:model.live="kindFilter" class="w-1/2 rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="all">{{ __('All Types') }}</option>
                        @foreach ($kinds as $kindCase)
                            <option value="{{ $kindCase->value }}">{{ $kindCase->shortLabel() }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="visibilityFilter" class="w-1/2 rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="all">{{ __('All Access') }}</option>
                        @foreach ($visibilities as $visCase)
                            <option value="{{ $visCase->value }}">{{ $visCase->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button
                type="button"
                wire:click="resetFilters"
                class="text-xs font-semibold text-slate-600 hover:text-brand-600 transition"
            >
                {{ __('Reset Filters') }}
            </button>
        </div>
    </div>

    {{-- Materials Table --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        @if ($materials->isEmpty())
            <div class="px-6 py-12 text-center">
                <p class="text-base font-semibold text-slate-800">{{ __('No lecture materials found') }}</p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ __('Try clearing your filters or publish a new file, link, or lecture note for a class.') }}
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('Material') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Class / Session / Month') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('Flags & Controls') }}</th>
                            <th class="px-4 py-3 text-center">{{ __('Order') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($materials as $material)
                            <tr wire:key="material-{{ $material->id }}" class="hover:bg-slate-50/70 transition">
                                <td class="px-4 py-4 align-top">
                                    <div class="flex items-start gap-3">
                                        <span class="mt-0.5 inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $material->kind->badgeClass() }}">
                                            {{ $material->kind->shortLabel() }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900">{{ $material->title }}</p>
                                            @if ($material->description)
                                                <p class="mt-0.5 text-xs text-slate-600 line-clamp-2">{{ $material->description }}</p>
                                            @endif
                                            @if ($material->isFile() && $material->file)
                                                <p class="mt-1 text-xs font-mono text-slate-500">
                                                    {{ $material->file->original_name }}
                                                    ({{ number_format(($material->file->size ?? 0) / 1024, 1) }} KB)
                                                </p>
                                            @elseif ($material->isLink() && $material->url)
                                                <a
                                                    href="{{ $material->url }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="mt-1 inline-block text-xs text-sky-600 hover:underline break-all"
                                                >
                                                    {{ $material->url }}
                                                </a>
                                            @elseif ($material->isNote() && $material->content)
                                                <p class="mt-1 text-xs text-slate-500 line-clamp-1">
                                                    {{ \Illuminate\Support\Str::limit(strip_tags($material->content), 90) }}
                                                </p>
                                            @elseif ($material->isPaper() && $material->quiz)
                                                <p class="mt-1 text-xs text-purple-700 font-medium">
                                                    {{ $material->quiz->title }}
                                                    &middot; {{ $material->quiz->mode->label() }}
                                                    @if ($material->quiz->time_limit_minutes)
                                                        &middot; {{ __(':min min', ['min' => $material->quiz->time_limit_minutes]) }}
                                                    @endif
                                                </p>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-4 align-top">
                                    <p class="font-medium text-slate-900">{{ $material->schoolClass?->title ?? __('Unknown Class') }}</p>
                                    <p class="mt-0.5 text-xs text-brand-700 font-semibold">
                                        {{ $material->month->format('F Y') }}
                                    </p>
                                    @if ($material->session)
                                        <p class="mt-0.5 text-xs text-slate-500">
                                            {{ __('Session') }}: {{ $material->session->date->format('M j, Y') }}
                                            @if ($material->session->title)
                                                &middot; {{ $material->session->title }}
                                            @endif
                                        </p>
                                    @else
                                        <p class="mt-0.5 text-xs text-slate-400">{{ __('Class-level material') }}</p>
                                    @endif
                                </td>

                                <td class="px-4 py-4 align-top">
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            type="button"
                                            wire:click="toggleFlag({{ $material->id }}, 'visibility')"
                                            class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold transition {{ $material->visibility->badgeClass() }}"
                                            title="{{ __('Click to toggle visibility') }}"
                                        >
                                            {{ $material->visibility->label() }}
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="toggleFlag({{ $material->id }}, 'is_printable')"
                                            class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold transition {{ $material->is_printable ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-500' }}"
                                            title="{{ __('Click to toggle printable status') }}"
                                        >
                                            {{ $material->is_printable ? __('Printable') : __('No Print') }}
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="toggleFlag({{ $material->id }}, 'is_downloadable')"
                                            class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold transition {{ $material->is_downloadable ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-500' }}"
                                            title="{{ __('Click to toggle downloadable status') }}"
                                        >
                                            {{ $material->is_downloadable ? __('Downloadable') : __('Stream Only') }}
                                        </button>
                                    </div>
                                </td>

                                <td class="px-4 py-4 align-top text-center font-mono text-xs text-slate-600">
                                    {{ $material->sort }}
                                </td>

                                <td class="px-4 py-4 align-top text-right whitespace-nowrap">
                                    <button
                                        type="button"
                                        wire:click="openEditModal({{ $material->id }})"
                                        class="text-xs font-semibold text-brand-600 hover:text-brand-800 mr-3"
                                    >
                                        {{ __('Edit') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="confirmDelete({{ $material->id }})"
                                        class="text-xs font-semibold text-rose-600 hover:text-rose-800"
                                    >
                                        {{ __('Delete') }}
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-slate-200 px-4 py-3">
                {{ $materials->links() }}
            </div>
        @endif
    </div>

    {{-- Create / Edit Modal --}}
    @if ($showFormModal)
        <div class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="w-full max-w-2xl rounded-2xl bg-white shadow-xl border border-slate-200 overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <h2 class="text-lg font-bold text-slate-900">
                        {{ $editingMaterialId ? __('Edit Lecture Material') : __('Publish Lecture Material') }}
                    </h2>
                    <button
                        type="button"
                        wire:click="$set('showFormModal', false)"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form wire:submit="saveMaterial" class="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Class') }} *</label>
                            <select wire:model.live="formClassId" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                                <option value="">{{ __('Select class...') }}</option>
                                @foreach ($this->availableClasses as $schoolClass)
                                    <option value="{{ $schoolClass->id }}">{{ $schoolClass->title }}</option>
                                @endforeach
                            </select>
                            @error('formClassId')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Session (Optional)') }}</label>
                            <select wire:model.live="formSessionId" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                                <option value="">{{ __('Class-level (no single session)') }}</option>
                                @foreach ($this->formSessions as $sessionOption)
                                    <option value="{{ $sessionOption->id }}">
                                        {{ $sessionOption->date->format('Y-m-d') }}{{ $sessionOption->title ? ' - '.$sessionOption->title : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('formSessionId')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Title') }} *</label>
                            <input
                                type="text"
                                wire:model="formTitle"
                                placeholder="{{ __('e.g. Week 3 Thermodynamics Tute & Notes') }}"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                            @error('formTitle')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Billing Month') }} *</label>
                            <input
                                type="month"
                                wire:model="formMonth"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                            @error('formMonth')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Description') }}</label>
                        <textarea
                            wire:model="formDescription"
                            rows="2"
                            placeholder="{{ __('Optional summary for enrolled students...') }}"
                            class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                        ></textarea>
                        @error('formDescription')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Material Kind Selector --}}
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-2">{{ __('Material Type') }} *</label>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            @foreach ($kinds as $kindCase)
                                <label class="cursor-pointer rounded-xl border p-3 text-center transition {{ $formKind === $kindCase->value ? 'border-brand-600 bg-brand-50 text-brand-900 font-semibold' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                                    <input type="radio" wire:model.live="formKind" value="{{ $kindCase->value }}" class="sr-only" />
                                    <span class="text-xs sm:text-sm">{{ $kindCase->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- Payload by Kind --}}
                    @if ($formKind === 'file')
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2">
                            <label class="block text-xs font-semibold text-slate-700">
                                {{ __('Upload File (PDF, MP4, MOV, MP3, Image, ZIP - up to 50 MB)') }}
                            </label>
                            @if ($existingFileName)
                                <p class="text-xs text-slate-600">
                                    {{ __('Current file') }}: <span class="font-mono font-semibold">{{ $existingFileName }}</span>
                                </p>
                            @endif
                            <input
                                type="file"
                                wire:model="formFile"
                                class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-600 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-brand-700"
                            />
                            <div wire:loading wire:target="formFile" class="text-xs text-brand-600 font-medium">
                                {{ __('Uploading file...') }}
                            </div>
                            @error('formFile')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @elseif ($formKind === 'link')
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('External URL') }} *</label>
                            <input
                                type="url"
                                wire:model="formUrl"
                                placeholder="https://..."
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                            @error('formUrl')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @elseif ($formKind === 'paper')
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Select Online Paper / Quiz') }} *</label>
                            <select wire:model="formQuizId" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                                <option value="">{{ __('Choose an online paper or quiz...') }}</option>
                                @foreach ($this->availableQuizzes as $quizOption)
                                    <option value="{{ $quizOption->id }}">
                                        {{ $quizOption->title }} ({{ $quizOption->mode->label() }} &middot; {{ $quizOption->status->label() }})
                                    </option>
                                @endforeach
                            </select>
                            @if ($this->availableQuizzes->isEmpty())
                                <p class="mt-1 text-xs text-amber-600">
                                    {{ __('No quizzes found for this class yet. Create one in Quiz Builder first.') }}
                                </p>
                            @endif
                            @error('formQuizId')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @else
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Lecture Note Content') }} *</label>
                            <textarea
                                wire:model="formContent"
                                rows="6"
                                placeholder="{{ __('Write detailed lesson notes, formulas, or revision instructions...') }}"
                                class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                            ></textarea>
                            @error('formContent')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    {{-- Access & Distribution Flags --}}
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Access Visibility') }}</label>
                                <select wire:model="formVisibility" class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500">
                                    @foreach ($visibilities as $visCase)
                                        <option value="{{ $visCase->value }}">{{ $visCase->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">{{ __('Sort Order') }}</label>
                                <input
                                    type="number"
                                    min="0"
                                    max="9999"
                                    wire:model="formSort"
                                    class="w-full rounded-xl border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                                />
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row gap-4 pt-1">
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                                <input type="checkbox" wire:model="formIsPrintable" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                                <span>{{ __('Printable (include in Printing Staff queue)') }}</span>
                            </label>

                            <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                                <input type="checkbox" wire:model="formIsDownloadable" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
                                <span>{{ __('Downloadable by eligible students') }}</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            wire:click="$set('showFormModal', false)"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            {{ __('Cancel') }}
                        </button>
                        <button
                            type="submit"
                            class="rounded-xl bg-brand-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"
                        >
                            {{ $editingMaterialId ? __('Save Changes') : __('Publish Material') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    @if ($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-slate-200 space-y-4">
                <h3 class="text-lg font-bold text-slate-900">{{ __('Delete Lecture Material?') }}</h3>
                <p class="text-sm text-slate-600">
                    {{ __('This will remove the lecture material from student and printing queues. Audit history is preserved.') }}
                </p>
                <div class="flex justify-end gap-3 pt-2">
                    <button
                        type="button"
                        wire:click="$set('showDeleteModal', false)"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        wire:click="deleteMaterial"
                        class="rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700"
                    >
                        {{ __('Delete') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
