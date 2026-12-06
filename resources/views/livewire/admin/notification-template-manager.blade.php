<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Notification Templates') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Customize email, in-app, push, and SMS message templates per language with dynamic placeholders (§13).') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @foreach ($locales as $locKey => $locLabel)
                <button
                    type="button"
                    wire:click="$set('selectedLocale', '{{ $locKey }}')"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $selectedLocale === $locKey ? 'bg-brand-600 text-white' : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-50' }}"
                >
                    {{ $locLabel }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex items-center justify-between gap-3">
        <input
            type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Filter event types (e.g. fee_due, payment_approved, absence_alert)...') }}"
            class="w-full sm:w-96 rounded-xl border border-slate-300 px-3.5 py-2 text-xs focus:border-brand-500 focus:ring-brand-500"
        />
        <span class="text-xs text-slate-500 shrink-0">{{ count($rows) }} {{ __('events') }}</span>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">{{ __('Event') }}</th>
                        <th class="px-4 py-3">{{ __('Subject & Body Preview') }}</th>
                        <th class="px-4 py-3">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($rows as $row)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <div class="font-bold text-slate-900">{{ $row['label'] }}</div>
                                <span class="font-mono text-[11px] text-slate-400">{{ $row['event_type'] }}</span>
                            </td>
                            <td class="px-4 py-3.5 max-w-md">
                                <div class="text-xs font-semibold text-slate-800 truncate">{{ $row['subject_template'] }}</div>
                                <div class="text-xs text-slate-500 truncate mt-0.5">{{ $row['body_template'] }}</div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                @if (! $row['is_customized'])
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                                        {{ __('System Default') }}
                                    </span>
                                @elseif ($row['is_active'])
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                        {{ __('Custom Active') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                        {{ __('Custom Paused') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap space-x-2">
                                <button
                                    type="button"
                                    wire:click="editTemplate('{{ $row['event_type'] }}')"
                                    class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                                >
                                    {{ __('Edit Template') }}
                                </button>
                                @if ($row['is_customized'])
                                    <button
                                        type="button"
                                        wire:click="resetToDefault('{{ $row['event_type'] }}')"
                                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                    >
                                        {{ __('Reset') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Edit Template Modal --}}
    @if ($showEditModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl border border-slate-200 max-w-2xl w-full p-6 space-y-4 shadow-xl max-h-[92vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">{{ __('Edit Template') }}: {{ $editingLabel }}</h3>
                        <p class="text-xs text-slate-500 font-mono">{{ $editingEventType }} · {{ $selectedLocale }}</p>
                    </div>
                    <button type="button" wire:click="closeEditModal" class="text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
                </div>

                @if ($errorMessage !== '')
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-medium text-rose-800">
                        {{ $errorMessage }}
                    </div>
                @endif

                <div class="rounded-xl border border-indigo-100 bg-indigo-50/50 p-3 text-xs space-y-1.5">
                    <div class="font-bold text-indigo-900">{{ __('Available Placeholders') }}</div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($editingPlaceholders as $ph)
                            <code class="px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-800 font-mono text-[11px]">&#123;&#123;{{ $ph }}&#125;&#125;</code>
                        @endforeach
                    </div>
                </div>

                <form wire:submit.prevent="saveTemplate" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Subject / Title Template') }}</label>
                        <input
                            type="text"
                            wire:model.live.debounce.200ms="subjectTemplate"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
                        />
                        @error('subjectTemplate') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Message Body Template (Email, In-App, Push)') }}</label>
                        <textarea
                            wire:model.live.debounce.200ms="bodyTemplate"
                            rows="4"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
                        ></textarea>
                        @error('bodyTemplate') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('SMS / Concise Alert Template (max 320 chars)') }}</label>
                        <textarea
                            wire:model.live.debounce.200ms="smsTemplate"
                            rows="2"
                            maxlength="320"
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm"
                        ></textarea>
                    </div>

                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                        <input type="checkbox" wire:model="isActive" class="rounded border-slate-300 text-brand-600" />
                        <span>{{ __('Enable custom template (uncheck to temporarily revert to system default)') }}</span>
                    </label>

                    @if ($preview !== null)
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2 text-xs">
                            <div class="font-bold uppercase tracking-wider text-slate-500 text-[10px]">{{ __('Live Sample Preview') }}</div>
                            <div><strong>{{ __('Subject') }}:</strong> {{ $preview['subject'] }}</div>
                            <div class="whitespace-pre-wrap text-slate-700"><strong>{{ __('Body') }}:</strong> {{ $preview['body'] }}</div>
                            <div class="text-slate-600"><strong>{{ __('SMS') }}:</strong> {{ $preview['sms'] }}</div>
                        </div>
                    @endif

                    <div class="flex items-center justify-between gap-2 pt-2">
                        <button
                            type="button"
                            wire:click="resetToDefault('{{ $editingEventType }}')"
                            class="text-xs font-semibold text-rose-600 hover:underline cursor-pointer"
                        >
                            {{ __('Reset to System Default') }}
                        </button>

                        <div class="flex gap-2">
                            <button
                                type="button"
                                wire:click="closeEditModal"
                                class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                            >
                                {{ __('Cancel') }}
                            </button>
                            <button
                                type="submit"
                                class="rounded-xl bg-brand-600 px-5 py-2 text-xs font-bold text-white hover:bg-brand-700 cursor-pointer"
                            >
                                {{ __('Save Template') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
