<x-layout>
    <x-card class="space-y-4">
        <h1 class="font-bold text-xl">{{ $company->name }} · {{ __('Payment history') }}</h1>
        @forelse($orders as $order)
            <a class="block rounded border p-3" href="{{ route('payments.show', $order) }}">
                <p class="font-semibold">{{ $order->currency }} {{ number_format($order->amount/100, 2) }} · {{ $order->gateway }}</p>
                <p class="text-sm">{{ $order->status }} · {{ $order->created_at->toDateString() }} · {{ __('Job') }} #{{ $order->job_id }}</p>
            </a>
        @empty
            <p>{{ __('No payments yet.') }}</p>
        @endforelse
        {{ $orders->links() }}
    </x-card>
</x-layout>
