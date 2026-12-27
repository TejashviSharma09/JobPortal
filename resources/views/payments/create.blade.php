<x-layout>
    <x-card class="space-y-5">
        <h1 class="text-xl font-bold">{{ __('Feature this job') }}</h1>
        <p class="text-sm text-slate-600">{{ $job->title }} · {{ __('30-day featured badge') }}</p>
        @include('discovery.errors')
        @if($gateways)
            <form method="POST" action="{{ route('payments.store', $job) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                @foreach($gateways as $key => $settings)
                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border bg-white p-4 has-[:checked]:border-indigo-600">
                        <span class="flex items-center gap-2"><input type="radio" name="gateway" value="{{ $key }}" @checked(old('gateway', $default) === $key) required>
                        {{ ['stripe'=>'Stripe','paypal'=>'PayPal','razorpay'=>'Razorpay','upi_qr'=>'UPI QR'][$key] }}</span>
                        <span class="font-semibold">{{ $settings['currency'] }} {{ number_format($settings['amount']/100, 2) }}</span>
                    </label>
                @endforeach
                <x-button>{{ __('Continue to secure payment') }}</x-button>
            </form>
        @else
            <p>{{ __('No payment gateways are configured.') }}</p>
        @endif
    </x-card>
</x-layout>
