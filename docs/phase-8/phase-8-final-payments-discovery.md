# Phase 8 completion: payments, AJAX applications, maps and Google reviews

## 1. Dedicated payment module

This implementation chooses an actual one-time purchase for the existing ATS:
company owners/admins can purchase a **30-day featured badge** for a published,
non-expired, non-held job. The badge does not reorder listings or bypass job
moderation, tenant policies or publication workflows. Ordinary postings stay
free. Prices are examples, configured in integer minor units: USD 9.99 for
Stripe/PayPal, INR 799 for Razorpay/UPI QR. Confirm these prices and the business
model before production. No recurring subscription, invoice/tax engine,
payouts, or automated refund initiation is included.

### Architecture

- `PaymentGateway` contract, `PaymentManager` runtime resolution, dedicated
  `PaymentServiceProvider` container registration, immutable `Checkout`,
  `PaymentSnapshot`, `WebhookEvent` DTOs, and individual gateway adapters.
- `StartPayment` reserves an order transactionally, validates tenant and
  published job, snapshots amount/currency/duration, and creates provider checkout
  outside the database transaction. Scoped client request UUID has a unique DB
  constraint; repeat requests return the existing order, not a second charge.
- `ApplyPayment` locks processor state, company, job and order, verifies the
  exact provider object, local reference, currency and amount, and writes
  the paid status, transaction identity, immutable grant and updated feature
  deadline in one transaction. Independent paid orders stack their periods
  without lost updates. Unique processor transaction key (shared across Razorpay
  and QR), provider external ID, and one grant per order are DB-level safeguards.
- `ReconcilePayment` uses shared cache locking, a deterministic PayPal capture
  idempotency ID, and read-before-apply checks. Queue jobs carry only order ID.
- Signed webhook receipts commit with fulfillment. Duplicate signed events
  return success without applying a second grant. Other callbacks, browser
  values, redirects, QR scans and screenshots never authorize fulfillment.
- Provider network calls have connection/request timeouts, no redirects, and
  no blind retries for uncertain create. A failed creation is `unknown`;
  a crash may leave `creating`. A matching signed webhook can recover the
  remote reference, or the operator can attach a provider object via verified
  reconciliation. Never create another checkout until the uncertain order
  is resolved. Payment provider idempotency support varies: Stripe create and
  PayPal create/capture use stable request IDs; Razorpay create is deliberately
  not automatically replayed.
- Refund/reversal/dispute notifications with a recognized transaction ID flag
  transactions for manual review and block an as-yet-ungranted entitlement.
  A late reversal never silently rewrites the paid audit or removes another
  purchased grant; existing promotion periods require operator adjustment.
  The review flag is visible in payment history/admin. Reconcile refunds and
  disputes against provider dashboards; unmatched or unsupported events need
  manual investigation. Do not treat this as automated chargeback accounting.

### User and operator flows

1. Sign in as a verified owner/admin. Open a public job belonging to the
   company, select **Feature this job**, and confirm password.
2. Choose an enabled gateway. The platform administrator can preselect one
   under Platform admin → Payments (recent password required). Runtime choice
   remains selectable by buyers. The default does not alter existing orders.
3. Continue to provider-hosted checkout, or scan the dynamic single-use QR.
   PayPal requires approval on its hosted page and an explicit authenticated
   POST on the payment-status page to capture; the return GET is read-only.
4. Payment status page shows provider-confirmed state; return parameters do not
   prove payment. Click Check status to reconcile. Webhooks and the scheduler
   also reconcile pending transactions, without capturing unapproved PayPal orders.
5. Find existing/pending orders through Company dashboard → Payment history.
   The platform dashboard exposes cross-company operational payment status to
   verified platform administrators but does not give them tenant checkout access.

### Configuration

All gateways are disabled by default. Configure test credentials in environment
or secret manager; do not commit credentials. Use canonical HTTPS APP_URL,
separate provider test/live accounts and webhook IDs/secrets, and ensure no
debugbar or request body logging on checkout/webhooks. Restrict server egress,
ensure database locks and shared cache, and configure worker timeouts above
job timeout (80s) and queue retry_after longer than the worker timeout.
Do not rotate/switch merchant account or sandbox mode while unpaid orders
exist without reconciling those orders. Disabling new purchases does not disable
existing reconciliation if credentials remain. Changing configured prices
does not change persisted order amounts.

See `.env.example` for `STRIPE_*`, `PAYPAL_*`, `RAZORPAY_*` and `UPI_QR_ENABLED`.
UPI QR uses Razorpay's enabled QR Codes feature with a fixed amount,
single-use QR, 30-minute expiry and reference note. GPay/BHIM and other
compatible UPI apps can scan it when supported by the merchant's provider.
No static merchant VPA QR or unverified/manual screenshot confirmation.
Gateway eligibility, currency and provider fees depend on merchant approval
and jurisdiction. Check India account eligibility and QR enablement.

Set up public HTTPS webhook endpoints:

| Gateway | URL path | Events |
| --- | --- | --- |
| Stripe | /api/v1/webhooks/payments/stripe | checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, checkout.session.expired, charge.refunded, charge.dispute.created |
| PayPal | /api/v1/webhooks/payments/paypal | PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.REFUNDED, PAYMENT.CAPTURE.REVERSED |
| Razorpay | /api/v1/webhooks/payments/razorpay | payment_link.paid, payment_link.expired, payment_link.cancelled, refund.processed, payment.dispute.created |
| Razorpay UPI QR | /api/v1/webhooks/payments/upi_qr | qr_code.credited, qr_code.closed, refund.processed, payment.dispute.created |

Configure both Razorpay endpoints if both methods are enabled; the same
webhook secret is configured for both. Stripe verifies timestamped raw-body
HMAC (300s tolerance), Razorpay verifies raw-body HMAC and dedupes by body hash,
PayPal verifies with its official webhook verification endpoint and configured
webhook ID (does not fetch a supplied certificate URL directly). Provider
retries and late notifications are legitimate; durable event and transaction
dedupe, rather than arbitrary timestamp rejection, handle Razorpay/PayPal replay.
The signed event is a notification, not direct proof of money: settlement
requires a fresh authenticated provider lookup and exact order binding.
Stripe checks succeeded PaymentIntent and captured, nonrefunded, nondisputed
charge; PayPal checks a completed matching capture; Razorpay checks a captured
payment, exact amount, currency, and no refund.
Temporary verification/HTTP failures return 503. A mismatched amount or
identity returns 409, bad signature 401. Monitor rejected provider events
and dashboard transactions. Unrelated signed events are acknowledged without
granting money. Do not expose provider request/response bodies in user logs.

### Scheduled recovery and tests

```bash
php artisan migrate
php artisan config:clear
php artisan payments:reconcile
php artisan payments:reconcile --order=<local-order-uuid> --external-id=<provider-object-id>
php artisan test --filter=PaymentAndDiscoveryTest
php artisan test
```

The existing scheduler runs the reconciliation command once per minute. Due
orders are queued in limited batches and use bounded backoff; retry exhaustion
requires manual investigation. A known provider object can only attach if its
authenticated reference, currency, price and original gateway match. If no
remote object exists, verify in the provider dashboard before starting a new
order. Never edit payment state or feature deadlines by hand to simulate payment.
Foreign keys restrict hard deletion of paid/pending jobs/companies to preserve
the payment audit; use existing soft-delete workflow.

Before live rollout run actual gateway test-mode checkout, provider webhook
delivery/retry, QR availability, partial/refunded payments, decline, expiry,
and concurrent MySQL webhook/checkout tests. The included tests use SQLite
and fake provider HTTP; they prove local invariants, not actual provider
approval, PCI compliance, merchant eligibility or concurrent MySQL execution.

Official API references:
- https://docs.stripe.com/api/checkout/sessions
- https://docs.stripe.com/webhooks
- https://developer.paypal.com/api/orders/v2
- https://developer.paypal.com/api/webhooks/v1
- https://razorpay.com/docs/api/payments/payment-links/
- https://razorpay.com/docs/payments/qr-codes/

## 2. AJAX application lists and per-page scripts

Both recruiter job applications and candidate My Applications use dedicated
Blade row partials. Requests with X-Requested-With: XMLHttpRequest and
Accept: application/json receive `{html,next}` from the **same authorized
route**. Recruiter cursor pagination retains the status filter; candidate page
pagination behavior remains unchanged. Next links work without JS; the
enhancement appends newly returned escaped Blade rows, deduplicates application
IDs, handles loading/errors, and preserves bulk-selection forms. Existing
authorization, CSRF and stale-transition checks remain server-side.

`resources/js/pages/applications.js` is a separate Vite entry point only on
those views. `resources/js/pages/job-location.js` is separate and only loaded
on job-detail pages with configured Embed key. No global external Maps SDK.

```bash
npm ci
npm run build
```

## 3. Free-tier Google Maps

On a nonremote job's detail page, use the stored location display name, not
candidate/home information or an invented office pin. The Maps card explicitly
labels the result approximate and supports:
- interactive location, nearby transit and nearby cafés search
- commute directions from a user-entered origin: transit/driving/walking
- open Google Maps externally, even without an Embed API key

Enable Maps Embed API in Google Cloud and set `GOOGLE_MAPS_EMBED_KEY` to a
browser key restricted by your HTTPS domain and Maps Embed API. Embed is
currently free with no per-request charge, but billing account and API key
are required. No JavaScript Maps SDK, paid geocoding, routes, or Places
calls are needed for these map interactions. Loading requires an explicit click
and never automatically requests the visitor's location. Recommend placing
Google's privacy/terms disclosures in the production site's own privacy policy.
https://developers.google.com/maps/documentation/embed/usage-and-billing

## 4. Company Google reviews

A verified platform operator checks the company identity against its actual
Google business listing, then saves a Place ID under Platform admin →
Companies. Users cannot map arbitrary high-rated businesses. Revocation of
verification or change of company name/website removes that mapping. Only
verified companies with public jobs expose reviews. Each public job page
links to the business on Google Maps even with the paid reviews API disabled.

Optional live reviews use Places API (New) Place Details on explicit click:
`GOOGLE_REVIEWS_ENABLED=true`, `GOOGLE_PLACES_KEY` (separate restricted
server/IP key), `GOOGLE_REVIEWS_DAILY_REQUESTS` (app cap; use a shared rate
limiter across all instances and Google Cloud quota limits).
Returns up to five reviews, ratings/count, reviewer name/profile link when
supplied, review link, text/time, Google Maps/third-party attribution, and
link to full listing. Render review text escaped and never cache or persist
Google review content; only the exempt Place ID is stored.
The Google Places review field is a billable SKU, separate from free Embed.
Before enabling, review Google pricing, applicable terms, attribution logo
requirements (the compact view uses text attribution), and privacy notice.
Verify Google API quota/charging; application rate limiting is not a billing
guarantee. Do not scrape Google, fabricate reviews or imply employee verification.

References:
- https://developers.google.com/maps/documentation/places/web-service/place-details
- https://developers.google.com/maps/documentation/places/web-service/policies

Live Google Maps/Places rendering requires credentials and a browser. Build
and HTTP-fake checks are included; the real account/billing/attribution and
interactive browser smoke tests are rollout requirements.
