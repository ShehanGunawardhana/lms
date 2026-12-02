<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">{{ __('Monthly Fees & Payment Slips (§7.5)') }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                {{ __('Review your monthly fee calculation with applicable discounts or concessions and upload bank payment slips for verification.') }}
            </p>
        </div>

        @hasrole('student')
            <a href="{{ route('student.dashboard') }}" class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 dark:text-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition-colors self-start sm:self-auto">
                &larr; {{ __('Student Dashboard') }}
            </a>
        @endhasrole
    </div>

    <!-- Flash Banners -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700">&times;</button>
        </div>
    @endif

    @if ($duplicateWarning)
        <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-800 dark:text-rose-200 flex items-start gap-3">
            <svg class="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
            </svg>
            <div>
                <p class="font-bold">{{ __('Duplicate Payment Slip Detected') }}</p>
                <p class="mt-0.5">{{ $duplicateWarning }}</p>
            </div>
        </div>
    @endif

    @if ($students->isEmpty())
        <x-card>
            <div class="py-10 text-center space-y-3">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ __('No Linked Student Profile Found') }}</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                    {{ __('Your account does not currently have an active student profile linked for fee payments.') }}
                </p>
                @hasrole('student')
                    <a href="{{ route('student.activate') }}" class="inline-flex items-center px-4 py-2 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 transition-colors">
                        {{ __('Activate Student Profile') }}
                    </a>
                @endhasrole
            </div>
        </x-card>
    @elseif ($student)
        <!-- Student / Class / Month Selector Bar -->
        <x-card>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                @if ($students->count() > 1)
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Student') }}</label>
                        <select wire:model.live="selectedStudentId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                            @foreach ($students as $candidate)
                                <option value="{{ $candidate->id }}">{{ $candidate->full_name }} ({{ $candidate->student_code }})</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Student Account') }}</label>
                        <div class="px-3 py-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 font-bold text-slate-800 dark:text-slate-200">
                            {{ $student->full_name }} <span class="text-slate-400 font-mono font-normal">({{ $student->student_code }})</span>
                        </div>
                    </div>
                @endif

                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Enrolled Class') }}</label>
                    <select wire:model.live="selectedClassId" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                        @forelse ($enrolledClasses as $cls)
                            <option value="{{ $cls->id }}">{{ $cls->title }} ({{ number_format((float) $cls->fee_amount, 2) }})</option>
                        @empty
                            <option value="">{{ __('No Active Class Enrollments') }}</option>
                        @endforelse
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">{{ __('Billing Month') }}</label>
                    <select wire:model.live="selectedMonth" class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5">
                        @foreach ($billingMonths as $m)
                            <option value="{{ $m['month_key'] }}">
                                {{ $m['month_label'] }} @if ($m['is_current_month']) — {{ __('Current Month') }} @endif
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-card>

        @if ($selectedClass && $slotStatus)
            @php
                $calc = $slotStatus['calculation'];
                /** @var \App\Enums\PaymentStatus $effectiveStatus */
                $effectiveStatus = $slotStatus['status'];
                /** @var \App\Models\Payment|null $latestPayment */
                $latestPayment = $slotStatus['latest_payment'];
            @endphp

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left Column: Calculated Fee Summary -->
                <div class="lg:col-span-5">
                    <x-card :title="__('Monthly Fee Breakdown')">
                        <div class="space-y-4 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="text-slate-500 dark:text-slate-400">{{ __('Status') }}</span>
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold {{ $effectiveStatus->badgeClass() }}">
                                    {{ $effectiveStatus->label() }}
                                </span>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-2.5">
                                <div class="flex justify-between">
                                    <span class="text-slate-600 dark:text-slate-300">{{ __('Class') }}</span>
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $selectedClass->title }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-600 dark:text-slate-300">{{ __('Billing Period') }}</span>
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $calc['month_label'] }}</span>
                                </div>
                                <div class="flex justify-between pt-2 border-t border-slate-200 dark:border-slate-700">
                                    <span class="text-slate-600 dark:text-slate-300">{{ __('Base Class Fee') }}</span>
                                    <span class="font-semibold text-slate-900 dark:text-white">{{ number_format((float) $calc['base_fee'], 2) }}</span>
                                </div>

                                @if ($calc['free_card_discount'] > 0)
                                    <div class="flex justify-between text-indigo-600 dark:text-indigo-400">
                                        <span>{{ $calc['free_card_type'] === 'full' ? __('Full Free Card (100%)') : __('Half-Fee Free Card (50%)') }}</span>
                                        <span class="font-bold">-{{ number_format((float) $calc['free_card_discount'], 2) }}</span>
                                    </div>
                                @endif

                                @foreach ($calc['discounts'] as $discountItem)
                                    <div class="flex justify-between text-emerald-600 dark:text-emerald-400">
                                        <span>{{ $discountItem['category_label'] }} ({{ $discountItem['type'] === 'percent' ? $discountItem['value'].'%' : number_format((float) $discountItem['value'], 2) }})</span>
                                        <span class="font-bold">-{{ number_format((float) $discountItem['amount_deducted'], 2) }}</span>
                                    </div>
                                @endforeach

                                <div class="flex justify-between items-center pt-2.5 border-t border-slate-200 dark:border-slate-700">
                                    <span class="font-bold text-slate-900 dark:text-white">{{ __('Net Payable Amount') }}</span>
                                    <span class="text-xl font-black text-brand-600 dark:text-brand-400">{{ number_format((float) $calc['net_amount'], 2) }}</span>
                                </div>
                            </div>

                            <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                <span>{{ __('Grace Period Ends') }}</span>
                                <span class="font-semibold {{ $calc['is_within_grace'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                                    {{ $calc['grace_ends_on']->format('M d, Y') }}
                                    ({{ $calc['is_within_grace'] ? __('Active') : __('Elapsed') }})
                                </span>
                            </div>

                            @if ($effectiveStatus === \App\Enums\PaymentStatus::Rejected && $latestPayment)
                                <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200">
                                    <p class="font-bold">{{ __('Previous Slip Rejected') }}</p>
                                    <p class="mt-1">{{ $latestPayment->reject_reason ?? __('No rejection reason provided.') }}</p>
                                    <p class="mt-1 text-[11px] opacity-80">{{ __('Please upload a new valid payment slip below.') }}</p>
                                </div>
                            @endif
                        </div>
                    </x-card>
                </div>

                <!-- Right Column: Slip Upload Form -->
                <div class="lg:col-span-7">
                    <x-card :title="__('Upload Payment Slip')">
                        @if ($calc['is_exempt'])
                            <div class="p-6 text-center rounded-2xl bg-purple-50 dark:bg-purple-950/30 border border-purple-200 dark:border-purple-800 space-y-2">
                                <p class="text-sm font-bold text-purple-900 dark:text-purple-200">{{ __('No Fee Payment Required') }}</p>
                                <p class="text-xs text-purple-700 dark:text-purple-300">
                                    {{ __('This class and month are marked exempt (Full Free Card, 100% concession, or free class). All eligible materials remain unlocked.') }}
                                </p>
                            </div>
                        @elseif ($effectiveStatus === \App\Enums\PaymentStatus::Paid)
                            <div class="p-6 text-center rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 space-y-3">
                                <p class="text-sm font-bold text-emerald-900 dark:text-emerald-200">{{ __('Payment Verified & Approved') }}</p>
                                <p class="text-xs text-emerald-700 dark:text-emerald-300">
                                    {{ __('Your payment slip for :month was approved on :date.', [
                                        'month' => $calc['month_label'],
                                        'date' => $latestPayment?->reviewed_at?->format('M d, Y') ?? $latestPayment?->submitted_at?->format('M d, Y'),
                                    ]) }}
                                </p>
                                @if ($latestPayment && $latestPayment->receipt)
                                    <div class="pt-1">
                                        <a href="{{ route('finance.receipts.download', $latestPayment->receipt) }}" target="_blank" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-sm transition-colors">
                                            <span>{{ __('Download Official Receipt (:num)', ['num' => $latestPayment->receipt->number]) }}</span>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @elseif ($effectiveStatus === \App\Enums\PaymentStatus::Pending && $latestPayment)
                            <div class="p-6 text-center rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 space-y-2">
                                <p class="text-sm font-bold text-amber-900 dark:text-amber-200">{{ __('Slip Pending Cashier Verification') }}</p>
                                <p class="text-xs text-amber-700 dark:text-amber-300">
                                    {{ __('Payment #:id was submitted on :date and is awaiting review by the institution cashier or administrator.', [
                                        'id' => $latestPayment->id,
                                        'date' => $latestPayment->submitted_at?->format('M d, Y H:i'),
                                    ]) }}
                                </p>
                            </div>
                        @else
                            <form wire:submit="submitPaymentSlip" class="space-y-4 text-xs">
                                <div>
                                    <label class="block text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1.5">
                                        {{ __('Payment Slip Document (PDF, JPG, PNG — Max 50 MB)') }} <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="file"
                                        wire:model="slipFile"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        class="w-full text-xs text-slate-700 dark:text-slate-200 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-brand-50 file:text-brand-700 hover:file:bg-brand-100 dark:file:bg-brand-950 dark:file:text-brand-300 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 p-1.5"
                                    />
                                    <div wire:loading wire:target="slipFile" class="text-[11px] text-brand-600 font-semibold mt-1">
                                        {{ __('Uploading slip preview...') }}
                                    </div>
                                    @error('slipFile')
                                        <p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1.5">
                                        {{ __('Bank / Transfer Reference Number') }}
                                    </label>
                                    <input
                                        type="text"
                                        wire:model="referenceNo"
                                        placeholder="{{ __('e.g. TXN-202612-88412') }}"
                                        class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3.5 py-2.5"
                                    />
                                    <p class="text-[10px] text-slate-400 mt-1">{{ __('Used to speed up verification and detect accidental duplicate submissions.') }}</p>
                                    @error('referenceNo')
                                        <p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1.5">
                                        {{ __('Payment Notes (Optional)') }}
                                    </label>
                                    <textarea
                                        wire:model="notes"
                                        rows="2"
                                        placeholder="{{ __('Bank branch, online transfer time, or payer name...') }}"
                                        class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3.5 py-2"
                                    ></textarea>
                                    @error('notes')
                                        <p class="text-[11px] text-rose-600 font-semibold mt-1">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="pt-2 flex items-center justify-between gap-3">
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ __('Payable:') }} <strong class="text-slate-900 dark:text-white">{{ number_format((float) $calc['net_amount'], 2) }}</strong>
                                    </span>
                                    <button
                                        type="submit"
                                        wire:loading.attr="disabled"
                                        class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 shadow-md shadow-brand-500/20 transition-all cursor-pointer disabled:opacity-60"
                                    >
                                        {{ __('Submit Slip for Verification') }}
                                    </button>
                                </div>
                            </form>
                        @endif
                    </x-card>
                </div>
            </div>
        @endif

        <!-- Payment Submission Ledger -->
        <x-card :title="__('Submitted Payment Slips History')">
            <div class="overflow-x-auto -mx-6">
                <table class="w-full text-left border-collapse min-w-[780px] text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50/50 dark:bg-slate-900/50">
                            <th class="py-3 px-6">{{ __('Month') }}</th>
                            <th class="py-3 px-4">{{ __('Class') }}</th>
                            <th class="py-3 px-4">{{ __('Amount') }}</th>
                            <th class="py-3 px-4">{{ __('Reference No') }}</th>
                            <th class="py-3 px-4">{{ __('Status') }}</th>
                            <th class="py-3 px-4">{{ __('Submitted') }}</th>
                            <th class="py-3 px-6 text-right">{{ __('Slip & Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                        @forelse ($paymentHistory as $item)
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition-colors">
                                <td class="py-3.5 px-6 font-bold text-slate-900 dark:text-white">{{ $item->month->format('F Y') }}</td>
                                <td class="py-3.5 px-4 text-slate-700 dark:text-slate-300 font-semibold">{{ $item->schoolClass?->title ?? '—' }}</td>
                                <td class="py-3.5 px-4 font-bold text-slate-900 dark:text-white">{{ number_format((float) $item->amount, 2) }}</td>
                                <td class="py-3.5 px-4 font-mono text-slate-500 dark:text-slate-400">{{ $item->reference_no ?? '—' }}</td>
                                <td class="py-3.5 px-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $item->status->badgeClass() }}">
                                        {{ $item->status->label() }}
                                    </span>
                                    @if ($item->isRejected() && ! empty($item->reject_reason))
                                        <p class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">{{ $item->reject_reason }}</p>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-slate-500 dark:text-slate-400">{{ $item->submitted_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="py-3.5 px-6 text-right space-x-2 whitespace-nowrap">
                                    @if ($item->isApproved() && $item->receipt)
                                        <a href="{{ route('finance.receipts.download', $item->receipt) }}" target="_blank" class="text-xs font-bold text-emerald-600 hover:text-emerald-500">
                                            {{ __('Receipt PDF') }} ({{ $item->receipt->number }})
                                        </a>
                                    @endif
                                    @if ($item->slipFile)
                                        <a href="{{ route('files.download', $item->slipFile->uuid) }}" target="_blank" class="text-xs font-bold text-brand-600 hover:text-brand-500">
                                            {{ __('View Slip') }}
                                        </a>
                                    @endif
                                    @if ($item->isRejected())
                                        <button type="button" wire:click="prepareReupload({{ $item->class_id }}, '{{ $item->month->toDateString() }}')" class="text-xs font-bold text-rose-600 hover:text-rose-500 cursor-pointer">
                                            {{ __('Re-upload') }}
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-10 text-center text-slate-400">
                                    {{ __('No payment slips submitted yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif
</div>
