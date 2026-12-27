<x-layout>
    <x-card class="space-y-4">
        <h1 class="text-xl font-semibold">{{ __('Payment status') }}</h1>
        <p class="text-sm text-slate-600">{{ $order->id }}</p>
        <div class="rounded-lg bg-slate-100 p-4">
            <p class="text-2xl font-bold">{{ $order->currency }} {{ number_format($order->amount/100, 2) }}</p>
            <p class="capitalize">{{ $order->status }}</p>
        </div>
        @if($order->review_required)
            <p class="font-semibold text-amber-700">{{ __('This payment requires support review after a refund or dispute.') }}</p>
        @elseif($order->paid_at)
            <p class="font-semibold text-green-700">{{ __('Payment verified. Featured period granted.') }}</p>
        @elseif($order->status === 'pending')
            @if($order->checkout_url)
                <a class="inline-block rounded bg-indigo-700 px-4 py-3 text-white" href="{{ $order->checkout_url }}" rel="noreferrer">{{ __('Open payment checkout') }}</a>
            @elseif($order->qr_url)
                <img class="mx-auto w-56 rounded border" src="{{ $order->qr_url }}" alt="{{ __('Scan with your UPI application') }}" referrerpolicy="no-referrer">
                <p class="text-sm">{{ __('Scan with GPay, BHIM or a compatible UPI app. The payment must be verified before fulfillment.') }}</p>
            @endif
        @elseif(in_array($order->status, ['creating','unknown']))
            <p class="text-amber-700">{{ __('Checkout creation is uncertain. Do not create another payment until support reconciles this order.') }}</p>
        @endif
        @if(!$order->paid_at && !$order->review_required && $order->external_id)
            <form method="POST" action="{{ route('payments.reconcile', $order) }}">@csrf<x-button>{{ $order->gateway === 'paypal' ? __('Confirm approved PayPal payment / Check status') : __('Check payment status') }}</x-button></form>
        @endif
        <a class="underline" href="{{ route('jobs.show', $order->job_id) }}">{{ __('Back to job') }}</a>
    </x-card>
</x-layout>
