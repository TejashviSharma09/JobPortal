<div class="mt-3 grid grid-cols-2 gap-4">
    <div>
        <x-label for="currency">{{ __('Currency code (optional)') }}</x-label>
        <x-text-input name="currency" placeholder="INR" />
    </div>
    <div>
        <x-label for="salary_period">{{ __('Salary period') }}</x-label>
        <select class="w-full rounded-md border p-2 text-sm" name="salary_period" id="salary_period">
            <option value="">{{ __('Unspecified') }}</option>
            @foreach(\App\Enums\SalaryPeriod::cases() as $period)
                <option value="{{ $period->value }}" @selected(old('salary_period') === $period->value)>{{ $period->label() }}</option>
            @endforeach
        </select>
        @error('salary_period') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
    </div>
    <div>
        <x-label for="salary_max">{{ __('Maximum salary (optional)') }}</x-label>
        <x-text-input name="salary_max" />
    </div>
</div>
<p class="mt-1 text-xs text-slate-500">{{ __('Provide both currency and period to store structured compensation. Otherwise units remain unspecified.') }}</p>