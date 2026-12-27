<?php
namespace Tests\Feature\Integrations;

use App\Models\{Company, Job, JobApplication, PaymentOrder, User};
use App\Payments\Actions\{ApplyPayment, StartPayment};
use App\Payments\DTO\PaymentSnapshot;
use App\Payments\PaymentManager;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

final class PaymentAndDiscoveryTest extends TestCase
{
    use FreshDatabase;

    private function setupPayment(): array
    {
        $this->withoutVite();
        config(['recruitment.coordination_store' => 'array']);
        foreach (['stripe','paypal','razorpay','upi_qr'] as $gateway) {
            config(["payments.gateways.$gateway.enabled" => true, "payments.gateways.$gateway.secret" => 'test-secret',
                "payments.gateways.$gateway.webhook" => 'webhook-secret']);
            if ($gateway !== 'stripe') config(["payments.gateways.$gateway.client" => 'test-client']);
        }
        $company = Company::factory()->create();
        $owner = User::factory()->create();
        $company->users()->attach($owner->id, ['role' => 'owner', 'status' => 'active']);
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null]);
        return [$company, $owner, $job];
    }

    private function stripeWebhook(string $raw, ?string $sig = null)
    {
        $timestamp = (string) now()->timestamp;
        return $this->call('POST', '/api/v1/webhooks/payments/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $sig ?? 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$raw, 'webhook-secret'),
        ], $raw);
    }

    public function test_stripe_checkout_idempotency_signature_verified_grant_and_tenant_isolation(): void
    {
        [$company, $owner, $job] = $this->setupPayment();
        $key = (string) Str::uuid();
        $reference = null;
        $amount = 999;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$reference, &$amount) {
            if ($request->method() === 'POST' && $request->url() === 'https://api.stripe.com/v1/checkout/sessions') {
                $reference = $request['client_reference_id'];
                $this->assertSame(999, (int) data_get($request->data(), 'line_items.0.price_data.unit_amount'));
                $this->assertTrue($request->hasHeader('Idempotency-Key', $reference));
                return Http::response(['id' => 'cs_demo', 'url' => 'https://checkout.stripe.com/test']);
            }
            return Http::response(['id' => 'cs_demo', 'client_reference_id' => $reference, 'mode' => 'payment',
                'payment_status' => 'paid', 'status' => 'complete', 'amount_total' => $amount, 'currency' => 'usd',
                'payment_intent' => ['id' => 'pi_demo', 'status' => 'succeeded', 'amount_received' => $amount, 'currency' => 'usd',
                    'latest_charge' => ['captured' => true, 'amount_refunded' => 0, 'disputed' => false]]]);
        });
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $this->post(route('payments.store', $job), ['gateway' => 'stripe','request_key' => $key,'amount' => 1])->assertRedirect();
        $order = PaymentOrder::firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertSame(999, $order->amount);
        $this->post(route('payments.store', $job), ['gateway' => 'stripe','request_key' => $key])->assertRedirect(route('payments.show', $order));
        Http::assertSentCount(1);
        $this->post(route('payments.store', $job), ['gateway' => 'paypal','request_key' => $key])->assertConflict();
        $this->get(route('payments.show', $order).'?paid=true')->assertOk()->assertSee('pending');
        $this->assertDatabaseCount('payment_grants', 0);
        $body = json_encode(['id'=>'evt_demo','type'=>'checkout.session.completed','data'=>['object'=>['id'=>'cs_demo']]]);
        $this->stripeWebhook($body, 't='.now()->timestamp.',v1=bad')->assertUnauthorized();
        $amount = 998;
        $this->stripeWebhook($body)->assertConflict();
        $this->assertDatabaseCount('payment_grants', 0);
        $amount = 999;
        $this->stripeWebhook($body)->assertOk();
        $this->assertDatabaseHas('payment_orders', ['id'=>$order->id,'status'=>'paid','transaction_id'=>'pi_demo']);
        $this->assertDatabaseCount('payment_grants', 1);
        $end = $job->fresh()->featured_until;
        $this->stripeWebhook($body)->assertOk()->assertJson(['duplicate'=>true]);
        $this->assertEquals($end, $job->fresh()->featured_until);
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at'=>time()])
            ->get(route('payments.show', $order))->assertForbidden();
    }

    public function test_paypal_capture_and_verified_webhook_use_server_order(): void
    {
        [, $owner, $job] = $this->setupPayment();
        $reference = null; $captured = false;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$reference, &$captured) {
            $url = $request->url();
            if (str_ends_with($url, '/v1/oauth2/token')) return Http::response(['access_token'=>'token']);
            if (str_ends_with($url, '/v2/checkout/orders')) {
                $reference = data_get($request->data(), 'purchase_units.0.custom_id');
                return Http::response(['id'=>'PAYPAL_ORDER','links'=>[['rel'=>'payer-action','href'=>'https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL_ORDER']]]);
            }
            if (str_ends_with($url, '/capture')) {
                $captured = true;
                $this->assertTrue($request->hasHeader('PayPal-Request-Id'));
                return Http::response(['status'=>'COMPLETED']);
            }
            if (str_ends_with($url, '/verify-webhook-signature')) return Http::response(['verification_status'=>'SUCCESS']);
            return Http::response(['id'=>'PAYPAL_ORDER','status'=>$captured?'COMPLETED':'APPROVED','purchase_units'=>[[
                'custom_id'=>$reference,'amount'=>['value'=>'9.99','currency_code'=>'USD'],
                'payments'=>['captures'=>$captured?[['id'=>'CAPTURE_ID','status'=>'COMPLETED','amount'=>['value'=>'9.99','currency_code'=>'USD']]]:[]],
            ]]]);
        });
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at'=>time()]);
        $this->post(route('payments.store', $job), ['gateway'=>'paypal','request_key'=>(string) Str::uuid()])->assertRedirect();
        $order = PaymentOrder::firstOrFail();
        $this->get(route('payments.show', $order).'?token=forged')->assertOk();
        $this->assertFalse($captured);
        $this->post(route('payments.reconcile', $order))->assertRedirect();
        $this->assertTrue($captured);
        $this->assertSame('paid', $order->fresh()->status);
        $headers = ['PAYPAL-AUTH-ALGO'=>'SHA256withRSA','PAYPAL-CERT-URL'=>'https://example.test/cert',
            'PAYPAL-TRANSMISSION-ID'=>'trans-id','PAYPAL-TRANSMISSION-SIG'=>'sig','PAYPAL-TRANSMISSION-TIME'=>now()->toISOString()];
        $this->postJson('/api/v1/webhooks/payments/paypal', ['id'=>'evt-paypal','event_type'=>'PAYMENT.CAPTURE.COMPLETED',
            'resource'=>['supplementary_data'=>['related_ids'=>['order_id'=>'PAYPAL_ORDER']]]], $headers)->assertOk();
        $this->assertDatabaseCount('payment_grants', 1);
    }

    public function test_razorpay_link_and_qr_both_verify_captured_payment_and_extend_grant(): void
    {
        [, $owner, $job] = $this->setupPayment();
        $references = [];
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$references) {
            $url = $request->url();
            if ($request->method() === 'POST' && str_ends_with($url, '/payment_links')) {
                $references['link'] = $request['reference_id'];
                return Http::response(['id'=>'plink_test','short_url'=>'https://rzp.io/i/demo']);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/qr_codes')) {
                $this->assertTrue($request['fixed_amount']);
                $this->assertSame('single_use', $request['usage']);
                $references['qr'] = data_get($request->data(), 'notes.order_id');
                return Http::response(['id'=>'qr_test','image_url'=>'https://rzp.io/i/qr']);
            }
            if (str_ends_with($url, '/plink_test')) return Http::response(['id'=>'plink_test','reference_id'=>$references['link'],
                'status'=>'paid','currency'=>'INR','amount'=>79900,'amount_paid'=>79900,'payments'=>[['payment_id'=>'pay_link']]]);
            if (str_ends_with($url, '/pay_link')) return Http::response(['id'=>'pay_link','status'=>'captured','amount'=>79900,'amount_refunded'=>0,'currency'=>'INR']);
            if (str_ends_with($url, '/qr_test')) return Http::response(['id'=>'qr_test','notes'=>['order_id'=>$references['qr']],
                'status'=>'closed','usage'=>'single_use','fixed_amount'=>true,'payment_amount'=>79900,'payments_count_received'=>1]);
            return Http::response(['items'=>[['id'=>'pay_qr','status'=>'captured','amount'=>79900,'amount_refunded'=>0,'currency'=>'INR']]]);
        });
        $start = app(StartPayment::class);
        $link = $start->execute($owner,$job,'razorpay',(string) Str::uuid());
        $qr = $start->execute($owner,$job,'upi_qr',(string) Str::uuid());
        $this->assertSame('pending', $link->status);
        $this->assertSame('pending', $qr->status);
        foreach (['razorpay'=>['payment_link.paid','payment_link','plink_test'], 'upi_qr'=>['qr_code.credited','qr_code','qr_test']] as $method => [$type,$entity,$id]) {
            $raw = json_encode(['event'=>$type,'payload'=>[$entity=>['entity'=>['id'=>$id]]]]);
            $this->call('POST','/api/v1/webhooks/payments/'.$method,[],[],[],[
                'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE'=>hash_hmac('sha256',$raw,'webhook-secret'),
            ],$raw)->assertOk();
        }
        $this->assertDatabaseCount('payment_grants',2);
        $this->assertEquals(now()->addDays(60)->format('Y-m-d H:i'), $job->fresh()->featured_until->format('Y-m-d H:i'));
        $this->assertSame('paid',$qr->fresh()->status);
    }

    public function test_default_admin_permission_and_atomic_duplicate_transaction_guard(): void
    {
        [, $owner, $job] = $this->setupPayment();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at'=>time()])->post(route('platform-admin.payments.default'), ['gateway'=>'paypal'])->assertForbidden();
        $admin = User::factory()->create(['is_platform_admin'=>true]);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at'=>time()])->post(route('platform-admin.payments.default'), ['gateway'=>'paypal'])->assertRedirect();
        $this->assertSame('paypal',app(PaymentManager::class)->default());
        Http::preventStrayRequests();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions'=>Http::sequence()->push(['id'=>'cs_first','url'=>'https://checkout.stripe.com/first'])->push(['id'=>'cs_second','url'=>'https://checkout.stripe.com/second'])]);
        $start = app(StartPayment::class);
        $one = $start->execute($owner,$job,'stripe',(string) Str::uuid());
        $two = $start->execute($owner,$job,'stripe',(string) Str::uuid());
        $apply = app(ApplyPayment::class);
        $apply->execute('stripe',new PaymentSnapshot('cs_first',$one->id,999,'USD',true,'pi_same'));
        try {
            $apply->execute('stripe',new PaymentSnapshot('cs_second',$two->id,999,'USD',true,'pi_same'));
            $this->fail('Duplicate transaction was not rejected');
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {}
        $this->assertDatabaseCount('payment_grants',1);
        $this->assertSame('pending',$two->fresh()->status);
        $this->assertEquals(now()->addDays(30)->format('Y-m-d H:i'),$job->fresh()->featured_until->format('Y-m-d H:i'));
    }

    public function test_uncertain_creation_is_not_retried_and_reversal_before_grant_is_quarantined(): void
    {
        [, $owner, $job] = $this->setupPayment();
        $key = (string) Str::uuid();
        Http::preventStrayRequests();
        Http::fake(['https://api.stripe.com/v1/checkout/sessions' => Http::failedConnection()]);
        $start = app(StartPayment::class);
        $order = $start->execute($owner, $job, 'stripe', $key);
        $this->assertSame('unknown', $order->status);
        $this->assertSame($order->id, $start->execute($owner, $job, 'stripe', $key)->id);
        $this->assertDatabaseCount('payment_orders', 1);
        $refund = json_encode(['id'=>'evt_refund','type'=>'charge.refunded','data'=>['object'=>['payment_intent'=>'pi_refunded']]]);
        $this->stripeWebhook($refund)->assertOk();
        $snapshot = new PaymentSnapshot('cs_recovered', $order->id, 999, 'USD', true, 'pi_refunded');
        app(ApplyPayment::class)->execute('stripe', $snapshot);
        $this->assertDatabaseCount('payment_grants', 0);
        $this->assertSame('review', $order->fresh()->status);
        $this->assertTrue($order->fresh()->review_required);
        $this->assertNull($job->fresh()->featured_until);
        $this->stripeWebhook($refund)->assertOk()->assertJson(['duplicate'=>true]);
    }

    public function test_ajax_fragments_enforce_tenant_and_review_mapping_is_operator_only(): void
    {
        [$company,$owner,$job] = $this->setupPayment();
        $job->jobApplications()->save(JobApplication::factory()->for(User::factory()->create(),'user')->make());
        $headers = ['X-Requested-With'=>'XMLHttpRequest','Accept'=>'application/json'];
        $this->actingAs($owner)->get(route('employer-job-post.applications',$job),$headers)->assertOk()->assertJsonStructure(['html','next']);
        $this->actingAs(User::factory()->create())->get(route('employer-job-post.applications',$job),$headers)->assertForbidden();
        $company->forceFill(['verified_at'=>now()])->save();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at'=>time()])->patch(route('platform-admin.google-place',$company),['place_id'=>'ChIJdemo'])->assertForbidden();
        $admin = User::factory()->create(['is_platform_admin'=>true]);
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at'=>time()])->patch(route('platform-admin.google-place',$company),['place_id'=>'ChIJdemo'])->assertRedirect();
        config(['google_maps.reviews_enabled'=>true,'google_maps.places_key'=>'places-secret','google_maps.embed_key'=>'embed-key']);
        Http::preventStrayRequests();
        Http::fake(['https://places.googleapis.com/v1/places/ChIJdemo'=>Http::response(['id'=>'ChIJdemo','rating'=>4.5,'userRatingCount'=>10,
            'reviews'=>[['authorAttribution'=>['displayName'=>'Reviewer'],'rating'=>5,'text'=>['text'=>'<script>test</script>']]]])]);
        $this->get(route('companies.google-reviews',$company))->assertOk()->assertSee('Reviewer')->assertSee('<script>test</script>')->assertDontSee('<script>test</script>',false);
        Http::assertSent(fn ($req) => $req->hasHeader('X-Goog-Api-Key','places-secret'));
        $this->get(route('jobs.show',$job))->assertOk()->assertSee('data-job-map',false)->assertDontSee('places-secret');
    }
}
