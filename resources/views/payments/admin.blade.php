<x-layout>
    @include('platform-admin.nav')
    <x-card class="space-y-4">
        <h1 class="text-xl font-bold">{{ __('Payment settings') }}</h1>
        @if($gateways)
            <form method="POST" action="{{ route('platform-admin.payments.default') }}" class="flex flex-wrap gap-3">
                @csrf
                <label>{{ __('Preselected gateway') }}
                    <select class="rounded border p-2" name="gateway">
                        @foreach($gateways as $key => $settings)
                            <option value="{{ $key }}" @selected($key === $default)>{{ $key }}</option>
                        @endforeach
                    </select>
                </label>
                <x-button>{{ __('Save default') }}</x-button>
            </form>
        @else
            <p>{{ __('No configured gateways.') }}</p>
        @endif
        @foreach($orders as $order)
            <div class="border-t pt-3 text-sm">
                <p class="font-semibold">{{ $order->gateway }} · {{ $order->currency }} {{ number_format($order->amount/100, 2) }} · {{ $order->status }}</p>
                <p class="break-all">{{ $order->id }} · {{ __('Company') }} #{{ $order->company_id }} · {{ __('Job') }} #{{ $order->job_id }}</p>
                @if($order->review_required)<p class="font-semibold text-red-700">{{ __("Refund/dispute review required") }}</p>@endif
                @if($order->last_error)<p class="text-amber-700">{{ $order->last_error }}</p>@endif
            </div>
        @endforeach
        {{ $orders->links() }}
    </x-card>
</x-layout>
