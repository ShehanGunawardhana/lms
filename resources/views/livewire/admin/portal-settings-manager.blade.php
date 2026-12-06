<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Institution & Portal Settings') }}</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ __('Configure modules, branding, attendance rules, fees, file uploads, chat, and notifications (§13, §19).') }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                wire:click="resetToDefaults"
                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
                {{ __('Reset Defaults') }}
            </button>
            <button
                type="button"
                wire:click="save"
                class="rounded-xl bg-brand-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-brand-700 shadow-xs cursor-pointer"
            >
                {{ __('Save Settings') }}
            </button>
        </div>
    </div>

    @if ($statusMessage !== '')
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 space-y-1">
            <div class="font-bold">{{ __('Please fix the following validation errors:') }}</div>
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Section Tabs --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-2 shadow-xs flex flex-wrap gap-1.5">
        @foreach ([
            'general' => __('Branding & Modules'),
            'academics' => __('Students & Quizzes'),
            'attendance' => __('Attendance'),
            'finance' => __('Fees & Printing'),
            'uploads' => __('File Uploads'),
            'communication' => __('Chat & Notifications'),
        ] as $tabKey => $tabLabel)
            <button
                type="button"
                wire:click="switchTab('{{ $tabKey }}')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition cursor-pointer {{ $activeTab === $tabKey ? 'bg-brand-600 text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}"
            >
                {{ $tabLabel }}
            </button>
        @endforeach
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        @if ($activeTab === 'general')
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">{{ __('Institution Branding & Regional Defaults') }}</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Institution Name') }}</label>
                        <input type="text" wire:model="institutionName" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('institutionName') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Contact Phone') }}</label>
                        <input type="text" wire:model="institutionPhone" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Campus Address') }}</label>
                        <input type="text" wire:model="institutionAddress" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Default Language (locale.default)') }}</label>
                        <select wire:model="localeDefault" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                            <option value="en">English (en)</option>
                            <option value="si">Sinhala (si)</option>
                            <option value="ta">Tamil (ta)</option>
                        </select>
                        @error('localeDefault') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Institution Timezone (timezone)') }}</label>
                        <select wire:model="timezone" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                            @foreach ($timezones as $tz)
                                <option value="{{ $tz }}">{{ $tz }}</option>
                            @endforeach
                        </select>
                        @error('timezone') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Institution Logo (JPG/PNG, max 5 MB)') }}</label>
                        <input type="file" wire:model="logoUpload" accept=".jpg,.jpeg,.png" class="block text-xs text-slate-600" />
                        @error('logoUpload') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">{{ __('Enabled Modules') }}</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                            <input type="checkbox" wire:model="modulesNursery" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                            <div class="text-xs">
                                <div class="font-bold text-slate-900">{{ __('Nursery Module (modules.nursery)') }}</div>
                                <div class="text-slate-500">{{ __('Activities feed, emergency safety profiles, and parent progress.') }}</div>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                            <input type="checkbox" wire:model="modulesInstitute" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                            <div class="text-xs">
                                <div class="font-bold text-slate-900">{{ __('Institute Module (modules.institute)') }}</div>
                                <div class="text-slate-500">{{ __('QR attendance stations, monthly fees, and printing limits.') }}</div>
                            </div>
                        </label>
                    </div>
                    @error('modulesNursery') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                </div>
            </div>
        @elseif ($activeTab === 'academics')
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">{{ __('Student IDs, Submissions & Live Quizzes') }}</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">{{ __('Student ID Format (student.id_format)') }}</label>
                        <input type="text" wire:model.live.debounce.250ms="studentIdFormat" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono" />
                        <p class="mt-1 text-xs text-slate-500">{{ __('Sample ID') }}: <span class="font-mono font-bold text-indigo-700">{{ $idPreview }}</span></p>
                        @error('studentIdFormat') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2">
                    <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                        <input type="checkbox" wire:model="submissionsAllowLate" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                        <div class="text-xs">
                            <div class="font-bold text-slate-900">submissions.allow_late</div>
                            <div class="text-slate-500">{{ __('Allow late uploads (flagged)') }}</div>
                        </div>
                    </label>

                    <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                        <input type="checkbox" wire:model="submissionsLockAfterReview" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                        <div class="text-xs">
                            <div class="font-bold text-slate-900">submissions.lock_after_review</div>
                            <div class="text-slate-500">{{ __('Lock submission once reviewed') }}</div>
                        </div>
                    </label>

                    <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                        <input type="checkbox" wire:model="quizLiveRequireCheckin" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                        <div class="text-xs">
                            <div class="font-bold text-slate-900">quiz.live.require_checkin</div>
                            <div class="text-slate-500">{{ __('Limit live quiz to checked-in students') }}</div>
                        </div>
                    </label>
                </div>
            </div>
        @elseif ($activeTab === 'attendance')
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">{{ __('QR Attendance Station Windows & Enforcement') }}</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">attendance.window_before_min</label>
                        <input type="number" min="0" max="240" wire:model="attendanceWindowBeforeMin" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('attendanceWindowBeforeMin') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">attendance.window_after_min</label>
                        <input type="number" min="0" max="240" wire:model="attendanceWindowAfterMin" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('attendanceWindowAfterMin') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">attendance.late_after_min</label>
                        <input type="number" min="0" max="240" wire:model="attendanceLateAfterMin" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('attendanceLateAfterMin') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">attendance.scan_rate_limit_per_min</label>
                        <input type="number" min="10" max="2000" wire:model="attendanceScanRateLimitPerMin" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                    </div>
                </div>

                <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                    <input type="checkbox" wire:model="attendanceBlockIfUnpaid" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                    <div class="text-xs">
                        <div class="font-bold text-slate-900">attendance.block_if_unpaid</div>
                        <div class="text-slate-500">{{ __('Block QR check-in when a student has overdue unpaid fees after the grace period.') }}</div>
                    </div>
                </label>
            </div>
        @elseif ($activeTab === 'finance')
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">{{ __('Monthly Fees & Printing Quota Limits') }}</h2>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">fees.grace_days</label>
                        <input type="number" min="0" max="31" wire:model="feesGraceDays" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('feesGraceDays') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">fees.reminder_days_before</label>
                        <input type="number" min="0" max="31" wire:model="feesReminderDaysBefore" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('feesReminderDaysBefore') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">printing.max_per_material_per_month</label>
                        <input type="number" min="1" max="100" wire:model="printingMaxPerMaterialPerMonth" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('printingMaxPerMaterialPerMonth') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        @elseif ($activeTab === 'uploads')
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">{{ __('File Upload Limits & ZIP Inspection Policy (§10)') }}</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">uploads.max_size_mb (1–50)</label>
                        <input type="number" min="1" max="50" wire:model="uploadsMaxSizeMb" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('uploadsMaxSizeMb') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">uploads.chunk_size_mb</label>
                        <input type="number" min="1" max="10" wire:model="uploadsChunkSizeMb" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('uploadsChunkSizeMb') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">uploads.zip_max_entries</label>
                        <input type="number" min="1" max="5000" wire:model="uploadsZipMaxEntries" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('uploadsZipMaxEntries') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">uploads.zip_max_uncompressed_mb</label>
                        <input type="number" min="1" max="1024" wire:model="uploadsZipMaxUncompressedMb" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('uploadsZipMaxUncompressedMb') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div class="sm:col-span-2 lg:col-span-4">
                        <label class="block text-xs font-bold text-slate-700 mb-1">uploads.allowed_types (comma-separated extensions)</label>
                        <input type="text" wire:model="uploadsAllowedTypesInput" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono" />
                        @error('uploadsAllowedTypesInput') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        @else
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">{{ __('Private Chat & Notification Channels (§11, §12)') }}</h2>

                <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 p-3.5 cursor-pointer">
                    <input type="checkbox" wire:model="chatEnabled" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                    <div class="text-xs">
                        <div class="font-bold text-slate-900">chat.enabled</div>
                        <div class="text-slate-500">{{ __('Enable 1:1 private class chat across the institution.') }}</div>
                    </div>
                </label>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">chat.hours (optional HH:MM-HH:MM)</label>
                        <input type="text" wire:model="chatHours" placeholder="08:00-17:00" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-mono" />
                        @error('chatHours') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">chat.retention_days (0 = keep forever)</label>
                        <input type="number" min="0" max="3650" wire:model="chatRetentionDays" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
                        @error('chatRetentionDays') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 space-y-2">
                    <div class="text-xs font-bold text-slate-700">notifications.channels</div>
                    <div class="flex flex-wrap gap-3">
                        @foreach (['mail' => 'Email', 'database' => 'In-App Bell', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'push' => 'PWA Web Push'] as $chKey => $chLabel)
                            <label class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                <input type="checkbox" wire:model="notificationsChannels" value="{{ $chKey }}" class="rounded border-slate-300 text-brand-600" />
                                <span>{{ __($chLabel) }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('notificationsChannels') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
                </div>
            </div>
        @endif
    </form>
</div>
