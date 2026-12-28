<?php
namespace App\Http\Controllers;

use App\Models\{Company, Job, PaymentOrder};
use App\Payments\Actions\{StartPayment, ReconcilePayment};
use App\Payments\PaymentManager;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class PaymentController extends Controller
{
    public function create(Job $job, PaymentManager $manager)
    {
        $this->authorize('update', Company::findOrFail($job->company_id));
        abort_unless(Job::publiclyVisible()->whereKey($job->id)->exists(), 404);
        $gateways = $manager->available();
        $default = $manager->default();
        $requestKey = (string) Str::uuid();
        if (request()->is('api/v1/spa/*')) {
            return response()->json(['data' => ['job_id' => $job->id, 'title' => $job->title, 'default' => $default,
                'gateways' => collect($gateways)->map(fn ($settings, $key) => ['key' => $key, 'amount' => $settings['amount'], 'currency' => $settings['currency']])->values()]]);
        }
        return view('payments.create', compact('job', 'gateways', 'default', 'requestKey'));
    }

    public function store(Request $request, Job $job, PaymentManager $manager, StartPayment $start)
    {
        if ($request->is('api/v1/spa/*')) \App\Services\Auth\SpaFrontend::url('/recruiter');
        $data = $request->validate(['gateway' => ['required', Rule::in(array_keys($manager->available()))], 'request_key' => ['required', 'uuid']]);
        $order = $start->execute($request->user(), $job, $data['gateway'], $data['request_key']);
        if (request()->is('api/v1/spa/*')) return response()->json(['data' => ['id' => $order->id]]);
        return to_route('payments.show', $order->id);
    }

    public function history(Company $company)
    {
        $this->authorize('update', $company);
        $orders = PaymentOrder::where('company_id', $company->id)->latest()->paginate(20);
        return view('payments.history', compact('orders', 'company'));
    }

    public function show(PaymentOrder $order)
    {
        $this->authorize('update', Company::findOrFail($order->company_id));
        if (request()->is('api/v1/spa/*')) {
            $pending = $order->status === 'pending' && !$order->paid_at && !$order->review_required;
            return response()->json(['data' => ['id' => $order->id, 'job_id' => $order->job_id, 'gateway' => $order->gateway,
                'amount' => $order->amount, 'currency' => $order->currency, 'status' => $order->status,
                'paid' => $order->paid_at !== null, 'review_required' => $order->review_required,
                'checkout_url' => $pending ? $order->checkout_url : null, 'qr_url' => $pending ? $order->qr_url : null,
                'can_reconcile' => !$order->paid_at && !$order->review_required && filled($order->external_id)]]);
        }
        return view('payments.show', compact('order'));
    }

    public function reconcile(PaymentOrder $order, ReconcilePayment $action)
    {
        $this->authorize('update', Company::findOrFail($order->company_id));
        $action->execute($order, capture: $order->gateway === 'paypal');
        if (request()->is('api/v1/spa/*')) return response()->json(['data' => ['id' => $order->id]]);
        return to_route('payments.show', $order->id);
    }

    public function admin(PaymentManager $manager)
    {
        return view('payments.admin', ['gateways' => $manager->available(), 'default' => $manager->default(),
            'orders' => PaymentOrder::latest()->paginate(20)]);
    }

    public function setDefault(Request $request, PaymentManager $manager)
    {
        $data = $request->validate(['gateway' => ['required', Rule::in(array_keys($manager->available()))]]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $data) {
            $actor = \App\Models\User::lockForUpdate()->findOrFail($request->user()->id);
            \Illuminate\Support\Facades\Gate::forUser($actor)->authorize('access-platform-admin');
            \Illuminate\Support\Facades\DB::table('payment_settings')->upsert([['key' => 'default', 'value' => $data['gateway']]], ['key'], ['value']);
            \App\Services\AuditTrail::record($actor, null, 'payment.default_updated', 'payment_setting', 'default', ['gateway' => $data['gateway']], 'platform');
        });
        if ($request->is('api/v1/spa/*')) return response()->noContent();
        return to_route('platform-admin.payments')->with('success', 'Default payment gateway updated.');
    }
}
