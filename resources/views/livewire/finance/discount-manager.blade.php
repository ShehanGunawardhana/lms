<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Fee Discounts & Concessions (§7.5)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Manage sibling discounts, half-fee concessions, merit scholarships, and fixed or percentage fee reductions.') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('finance.payments') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors">
                &larr; {{ __('Verification Queue') }}
            </a>
            <button
                type="button"
                wire:click="openGrantModal"
                class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm shadow-brand-500/20 inline-flex items-center gap-1.5 transition-all cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                </svg>
                <span>{{ __('Grant Discount') }}</span>
            </button>
        </div>
    </div>

    <!-- Flash Banner -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-card class="border-l-4 border-l-brand-600">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Active Discounts') }}</p>
            <p class="text-2xl font-black text-slate-900 dark:text-white mt-1">{{ $metrics['active'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-sky-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Sibling Discounts') }}</p>
            <p class="text-2xl font-black text-sky-600 dark:text-sky-400 mt-1">{{ $metrics['sibling'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-indigo-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Half-Fee Concessions') }}</p>
            <p class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1">{{ $metrics['half_fee'] }}</p>
        </x-card>

        <x-card class="border-l-4 border-l-emerald-500">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">{{ __('Students Benefiting') }}</p>
            <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ $metrics['students'] }}</p>
        </x-card>
    </div>

    <!-- Filters Bar -->
    <x-card>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Search') }}</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('Student, code, or reason...') }}"
                    class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"
                />
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Category') }}</label>
                <select wire:model.live="categoryFilter" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="all">{{ __('All Categories') }}</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class Scope') }}</label>
                <select wire:model.live="scopeFilter" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="all">{{ __('All Scopes') }}</option>
                    <option value="global">{{ __('All Classes (Global)') }}</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Status') }}</label>
                <select wire:model.live="activeFilter" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2">
                    <option value="active">{{ __('Active Only') }}</option>
                    <option value="inactive">{{ __('Inactive Only') }}</option>
                    <option value="all">{{ __('All Discounts') }}</option>
                </select>
            </div>

            <div>
                <button type="button" wire:click="resetFilters" class="w-full px-3 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors cursor-pointer">
                    {{ __('Reset Filters') }}
                </button>
            </div>
        </div>
    </x-card>

    <!-- Discounts Ledger Table -->
    <x-card :title="__('Configured Student Fee Discounts')">
        <div class="overflow-x-auto -mx-6">
            <table class="w-full text-left border-collapse min-w-[920px] text-xs">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                        <th class="py-3 px-6">{{ __('Student') }}</th>
                        <th class="py-3 px-4">{{ __('Category & Rate') }}</th>
                        <th class="py-3 px-4">{{ __('Class Scope') }}</th>
                        <th class="py-3 px-4">{{ __('Effective Window') }}</th>
                        <th class="py-3 px-4">{{ __('Reason & Granted By') }}</th>
                        <th class="py-3 px-4">{{ __('State') }}</th>
                        <th class="py-3 px-6 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    @forelse ($discounts as $item)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                            <td class="py-3.5 px-6">
                                @if ($item->student)
                                    <a href="{{ route('students.profile', $item->student) }}" class="font-bold text-slate-900 dark:text-white hover:text-brand-600">
                                        {{ $item->student->full_name }}
                                    </a>
                                    <p class="font-mono text-[10px] text-slate-400">{{ $item->student->student_code }}</p>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 space-y-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold {{ $item->category->badgeClass() }}">
                                    {{ $item->category->label() }}
                                </span>
                                <p class="font-mono font-black text-slate-900 dark:text-white">
                                    {{ $item->type === \App\Enums\DiscountType::Percent ? number_format((float) $item->value, 1).'%' : number_format((float) $item->value, 2).' '.__('Fixed') }}
                                </p>
                            </td>
                            <td class="py-3.5 px-4 font-semibold text-slate-700 dark:text-slate-300">
                                {{ $item->schoolClass?->title ?? __('All Enrolled Classes') }}
                            </td>
                            <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300">
                                <p>{{ $item->starts_on->format('Y-m-d') }}</p>
                                <p class="text-[10px] text-slate-400">
                                    &rarr; {{ $item->ends_on ? $item->ends_on->format('Y-m-d') : __('Ongoing') }}
                                </p>
                            </td>
                            <td class="py-3.5 px-4">
                                <p class="text-slate-800 dark:text-slate-200 max-w-[220px] truncate" title="{{ $item->reason }}">{{ $item->reason }}</p>
                                <p class="text-[10px] text-slate-400">{{ $item->grantedBy?->name ?? '—' }}</p>
                            </td>
                            <td class="py-3.5 px-4">
                                @if ($item->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                                        {{ __('Active') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                        {{ __('Inactive') }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-6 text-right space-x-2 whitespace-nowrap">
                                <button type="button" wire:click="openEditModal({{ $item->id }})" class="text-xs font-bold text-brand-600 hover:text-brand-500 cursor-pointer">
                                    {{ __('Edit') }}
                                </button>
                                <button type="button" wire:click="toggleActive({{ $item->id }})" class="text-xs font-bold {{ $item->is_active ? 'text-amber-600 hover:text-amber-500' : 'text-emerald-600 hover:text-emerald-500' }} cursor-pointer">
                                    {{ $item->is_active ? __('Pause') : __('Activate') }}
                                </button>
                                <button type="button" wire:click="deleteDiscount({{ $item->id }})" class="text-xs font-bold text-rose-600 hover:text-rose-500 cursor-pointer">
                                    {{ __('Delete') }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-slate-400">
                                {{ __('No discounts match the current filter.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $discounts->links() }}
        </div>
    </x-card>

    <!-- Grant Discount Modal -->
    @if ($showGrantModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
            <div class="w-full max-w-xl rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                    <h3 class="text-base font-black text-slate-900 dark:text-white">{{ __('Grant Fee Discount or Concession') }}</h3>
                    <button type="button" wire:click="closeGrantModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                <form wire:submit="confirmGrant" class="p-6 space-y-4 max-h-[82vh] overflow-y-auto text-xs">
                    @error('grantModal')
                        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 font-semibold">
                            {{ $message }}
                        </div>
                    @enderror

                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Student') }} *</label>
                        <select wire:model.live="grantStudentId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                            <option value="">{{ __('Select student...') }}</option>
                            @foreach ($students as $st)
                                <option value="{{ $st->id }}">{{ $st->full_name }} ({{ $st->student_code }})</option>
                            @endforeach
                        </select>
                        @error('grantStudentId') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Category') }} *</label>
                            <select wire:model.live="grantCategory" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class Scope') }}</label>
                            <select wire:model="grantClassId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                                <option value="">{{ __('All Enrolled Classes') }}</option>
                                @foreach ($classes as $cls)
                                    <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if ($grantCategory === 'sibling' && $detectedSiblings->isNotEmpty())
                        <div class="p-3.5 rounded-2xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 space-y-2">
                            <p class="font-bold text-sky-900 dark:text-sky-200">{{ __('Linked Sibling(s) Detected via Guardian:') }}</p>
                            <div class="space-y-1.5">
                                @foreach ($detectedSiblings as $sib)
                                    <label class="flex items-center gap-2 text-sky-800 dark:text-sky-300 cursor-pointer">
                                        <input type="checkbox" wire:model="selectedSiblingIds" value="{{ $sib->id }}" class="rounded border-sky-300 text-sky-600" />
                                        <span>{{ __('Also apply this sibling discount to') }} <strong>{{ $sib->full_name }}</strong> ({{ $sib->student_code }})</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Discount Type') }} *</label>
                            <select wire:model.live="grantType" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                                @foreach ($types as $tp)
                                    <option value="{{ $tp->value }}">{{ $tp->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">
                                {{ $grantType === 'percent' ? __('Percentage (%)') : __('Fixed Amount') }} *
                            </label>
                            <input type="number" step="0.01" min="0.01" wire:model="grantValue" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5" />
                            @error('grantValue') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Starts On') }} *</label>
                            <input type="date" wire:model="grantStartsOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5" />
                            @error('grantStartsOn') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Ends On (Optional)') }}</label>
                            <input type="date" wire:model="grantEndsOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5" />
                            @error('grantEndsOn') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Reason / Authorization Note') }} *</label>
                        <textarea wire:model="grantReason" rows="2" placeholder="{{ __('e.g. Two siblings enrolled under guardian account; half-fee board approval...') }}" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"></textarea>
                        @error('grantReason') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="pt-2 flex justify-end gap-2">
                        <button type="button" wire:click="closeGrantModal" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">{{ __('Cancel') }}</button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm cursor-pointer">{{ __('Save Discount') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Edit Discount Modal -->
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
            <div class="w-full max-w-xl rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                    <h3 class="text-base font-black text-slate-900 dark:text-white">{{ __('Edit Fee Discount') }}</h3>
                    <button type="button" wire:click="closeEditModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                <form wire:submit="confirmEdit" class="p-6 space-y-4 max-h-[82vh] overflow-y-auto text-xs">
                    @error('editModal')
                        <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 font-semibold">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Category') }} *</label>
                            <select wire:model="editCategory" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Class Scope') }}</label>
                            <select wire:model="editClassId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                                <option value="">{{ __('All Enrolled Classes') }}</option>
                                @foreach ($classes as $cls)
                                    <option value="{{ $cls->id }}">{{ $cls->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Discount Type') }} *</label>
                            <select wire:model.live="editType" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                                @foreach ($types as $tp)
                                    <option value="{{ $tp->value }}">{{ $tp->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Value') }} *</label>
                            <input type="number" step="0.01" min="0.01" wire:model="editValue" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5" />
                            @error('editValue') <p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Starts On') }} *</label>
                            <input type="date" wire:model="editStartsOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5" />
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Ends On') }}</label>
                            <input type="date" wire:model="editEndsOn" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Reason') }} *</label>
                        <textarea wire:model="editReason" rows="2" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2"></textarea>
                    </div>

                    <label class="flex items-center gap-2 text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" wire:model="editIsActive" class="rounded border-slate-300 text-brand-600" />
                        <span class="font-semibold">{{ __('Discount currently active') }}</span>
                    </label>

                    <div class="pt-2 flex justify-end gap-2">
                        <button type="button" wire:click="closeEditModal" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">{{ __('Cancel') }}</button>
                        <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-sm cursor-pointer">{{ __('Update Discount') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
