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
        return view('payments.create', compact('job', 'gateways', 'default', 'requestKey'));
    }

    public function store(Request $request, Job $job, PaymentManager $manager, StartPayment $start)
    {
        $data = $request->validate(['gateway' => ['required', Rule::in(array_keys($manager->available()))], 'request_key' => ['required', 'uuid']]);
        $order = $start->execute($request->user(), $job, $data['gateway'], $data['request_key']);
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
        return view('payments.show', compact('order'));
    }

    public function reconcile(PaymentOrder $order, ReconcilePayment $action)
    {
        $this->authorize('update', Company::findOrFail($order->company_id));
        $action->execute($order, capture: $order->gateway === 'paypal');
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
        return to_route('platform-admin.payments')->with('success', 'Default payment gateway updated.');
    }
}
