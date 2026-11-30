<div>
    <form wire:submit.prevent="activate" class="space-y-4">
        <!-- Student ID Code -->
        <div>
            <label for="student_code" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                {{ __('Student ID Code') }} <span class="text-rose-500">*</span>
            </label>
            <input 
                id="student_code" 
                type="text" 
                wire:model.defer="student_code" 
                placeholder="e.g. INS-26-00001" 
                class="w-full text-xs font-mono rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500 focus:border-brand-500 @error('student_code') border-rose-400 @enderror"
                required
                autofocus
            />
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Printed on your Student ID card or admission letter.') }}</p>
            @error('student_code')
                <p class="text-[11px] text-rose-500 font-semibold mt-1">{{ $message }}</p>
            @enderror
        </div>

        <!-- Date of Birth Verification -->
        <div>
            <label for="dob" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                {{ __('Date of Birth (Verification)') }} <span class="text-rose-500">*</span>
            </label>
            <input 
                id="dob" 
                type="date" 
                wire:model.defer="dob" 
                class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500 focus:border-brand-500 @error('dob') border-rose-400 @enderror"
                required
            />
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Must match the birth date on your registration records.') }}</p>
            @error('dob')
                <p class="text-[11px] text-rose-500 font-semibold mt-1">{{ $message }}</p>
            @enderror
        </div>

        <!-- Student Login Email -->
        <div>
            <label for="email" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                {{ __('Student Email Address') }} <span class="text-rose-500">*</span>
            </label>
            <input 
                id="email" 
                type="email" 
                wire:model.defer="email" 
                placeholder="student@institution.edu" 
                class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500 focus:border-brand-500 @error('email') border-rose-400 @enderror"
                required
            />
            @error('email')
                <p class="text-[11px] text-rose-500 font-semibold mt-1">{{ $message }}</p>
            @enderror
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                {{ __('Create Password') }} <span class="text-rose-500">*</span>
            </label>
            <input 
                id="password" 
                type="password" 
                wire:model.defer="password" 
                placeholder="••••••••" 
                class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500 focus:border-brand-500 @error('password') border-rose-400 @enderror"
                required
            />
            <p class="text-[10px] text-slate-400 mt-0.5">{{ __('Minimum 8 characters.') }}</p>
            @error('password')
                <p class="text-[11px] text-rose-500 font-semibold mt-1">{{ $message }}</p>
            @enderror
        </div>

        <!-- Confirm Password -->
        <div>
            <label for="password_confirmation" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                {{ __('Confirm Password') }} <span class="text-rose-500">*</span>
            </label>
            <input 
                id="password_confirmation" 
                type="password" 
                wire:model.defer="password_confirmation" 
                placeholder="••••••••" 
                class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white px-3 py-2.5 focus:ring-brand-500 focus:border-brand-500"
                required
            />
        </div>

        <!-- Terms Agreement -->
        <div class="pt-2">
            <label class="flex items-start gap-2.5 cursor-pointer">
                <input 
                    type="checkbox" 
                    wire:model.defer="terms_agreed" 
                    class="mt-0.5 rounded text-brand-600 focus:ring-brand-500 border-slate-300 dark:border-slate-700" 
                    required 
                />
                <span class="text-xs text-slate-600 dark:text-slate-400">
                    {{ __('I agree to the institutional IT regulations and portal terms of use.') }}
                </span>
            </label>
            @error('terms_agreed')
                <p class="text-[11px] text-rose-500 font-semibold mt-1">{{ $message }}</p>
            @enderror
        </div>

        <!-- Submit Button -->
        <div class="pt-3">
            <button 
                type="submit" 
                class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-gradient-to-r from-brand-600 to-brand-700 hover:from-brand-500 hover:to-brand-600 active:scale-[0.98] shadow-md shadow-brand-500/20 transition-all cursor-pointer">
                {{ __('Activate Account & Launch Portal') }}
            </button>
        </div>

        <!-- Back to Login -->
        <div class="pt-3 text-center border-t border-slate-100 dark:border-slate-800 text-xs text-slate-500">
            {{ __('Already activated your account?') }}
            <a href="{{ route('login') }}" class="font-bold text-brand-600 hover:text-brand-700 hover:underline ml-1">
                {{ __('Sign In here') }}
            </a>
        </div>
    </form>
</div>
