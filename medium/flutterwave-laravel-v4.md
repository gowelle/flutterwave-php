# A Laravel Package for Flutterwave v4 That Handles the Hard Parts

### Direct charges, card encryption, PIN/OTP flows, webhooks, and payouts, without hand-rolling the plumbing.

If you have taken a payment in East or West Africa, you know the demo is the easy part.

A card charge is rarely one request. It is an encrypted payload, then maybe a PIN, an OTP, a 3-D Secure redirect, or an approval on the customer's phone. Mobile money adds its own timing. Webhooks arrive after the fact, and sometimes not in the order you expect. Every market brings a different mix of banks, networks, currencies, and failure modes that only show up in production.

Flutterwave v4 improved the API side of this. The orchestrator endpoint creates a customer, a payment method, and a charge in one call, and the response tells you exactly what the customer needs to do next. But on the Laravel side you still have to wire the HTTP client, cache the OAuth token, encrypt card data the way Flutterwave requires, verify webhook signatures, and model a charge that can sit in `requires_action` for several minutes.

That is the gap [gowelle/flutterwave-php](https://github.com/gowelle/flutterwave-php) fills. It is a Laravel package for Flutterwave v4, currently at v3.2.3, and this post is a tour of what it does and how the pieces fit together.

## What is in the box

The package covers the parts of v4 that a typical Laravel product needs:

- Direct charges through the orchestrator, with a typed status and next-action model
- Card, mobile money, and bank account payment methods
- PIN, OTP, and AVS authorization steps
- Customers, payment methods, orders, refunds, chargebacks, and fees
- Bank payout, mobile money payout, and wallet transfer flows
- Bank lists, mobile networks, and account resolution
- Virtual accounts, wallets, balances, statements, and settlements
- Webhooks with signature verification and typed events
- Database-backed charge sessions for multi-step payments
- Livewire and Vue payment UI components
- Built-in retries, rate limiting, idempotency keys, and trace IDs
- English, Swahili, and French translations for the UI components

That is a lot of surface. If a service you need is missing, `Flutterwave::api()` exposes the lower-level request methods, so you are not blocked while waiting for a release. The rest of this post focuses on the parts that are hardest to get right by hand.

## Why a Laravel package at all

You can call Flutterwave with `Http::withToken(...)->post(...)` and be done in an afternoon. I did that more than once. The problem is everything that accumulates around that one call: token refresh, encrypted card payloads, idempotency headers, retry behavior, signature checks, and a charge state machine that spans multiple requests.

The package is built around a few opinions:

- One service per domain, reachable from a single facade, so `Flutterwave::transfers()` and `Flutterwave::banks()` read the way you think about them.
- Typed request and response objects instead of loose arrays, so your IDE and static analysis can help you.
- Laravel-native integration: config publishing, migrations, events, a webhook route, and container bindings for the service contracts.
- Sensible defaults for the boring reliability work, with config keys when you need to change them.

The other benefit is consistency. A bank lookup, a refund, and a payout all go through the same header builder, auth service, retry handler, and error mapper. When you change a timeout policy or an error message, it applies everywhere instead of in one controller.

## Install and verify

```bash
composer require gowelle/flutterwave-php
php artisan vendor:publish --tag="flutterwave-config"
php artisan flutterwave:verify
```

Laravel auto-discovers the service provider and the `Flutterwave` facade. Add your credentials to `.env`:

```env
FLUTTERWAVE_CLIENT_ID=
FLUTTERWAVE_CLIENT_SECRET=
FLUTTERWAVE_SECRET_HASH=
FLUTTERWAVE_ENCRYPTION_KEY=
FLUTTERWAVE_ENVIRONMENT=staging
```

`flutterwave:verify` requests an OAuth token with your credentials, so a bad key fails at deploy time instead of at checkout. The package caches that token and refreshes it shortly before expiry, so you are not requesting a new one on every charge.

If you want charge sessions, publish and run the migrations too:

```bash
php artisan vendor:publish --tag="flutterwave-migrations"
php artisan migrate
```

## The direct charge, end to end

The orchestrator is the shortest path from "customer wants to pay" to "money moved." You send the customer, the payment method, and the charge in one request.

The part people underestimate is the card payload. Flutterwave requires the card number, CVV, and expiry to be encrypted with AES-256-GCM using a 12-character nonce before they leave your server. That is a small pile of cryptography you should not want to own. `ChargeRequestBuilder` handles it:

```php
use Gowelle\Flutterwave\Builders\ChargeRequestBuilder;
use Gowelle\Flutterwave\Facades\Flutterwave;

$request = ChargeRequestBuilder::for('ORDER-' . $order->id)
    ->amount(45000, 'TZS')
    ->customer($order->email, 'Amina', 'Mwinyi', '+255712345678')
    ->card(
        cardNumber: '5531886652142950', // Flutterwave test card
        expiryMonth: '09',
        expiryYear: '32',
        cvv: '564',
    )
    ->redirectUrl(route('checkout.callback'))
    ->meta(['order_id' => $order->id])
    ->build();

$charge = Flutterwave::directCharge()->create($request->toArray());
```

`build()` validates the fields, encrypts the card data with your encryption key, and returns a typed DTO. `toArray()` gives you the API payload with the plaintext card values gone. The same builder covers mobile money and bank accounts:

```php
->mobileMoney('VODACOM', '255712345678')
->bankAccount('0123456789', '044')
```

A charge often comes back as `requires_action` rather than `succeeded`. `DirectChargeData` gives you an enum and a next-action object, so you branch on intent instead of guessing at array keys:

```php
if ($charge->status->isSuccessful()) {
    // Fulfil the order.
} elseif ($charge->status->requiresAction()) {
    if ($charge->nextAction->requiresCustomerInput()) {
        // Render a PIN or OTP form.
    } elseif ($charge->nextAction->requiresRedirect()) {
        return redirect($charge->getRedirectUrl());
    }
}
```

There is also `isTerminal()`, which tells you when no further action is possible, whether that is `succeeded`, `failed`, `cancelled`, or `timeout`.

## PIN, OTP, and AVS

When the customer responds, you send the authorization back to the same charge. Each shape is a factory method, so you are not rebuilding the request body from memory:

```php
use Gowelle\Flutterwave\Data\AuthorizationData;
use Gowelle\Flutterwave\Support\EncryptionService;

// PIN: encrypt with your key and the nonce Flutterwave returned
$encryption = new EncryptionService(config('flutterwave.encryption_key'));
$encryptedPin = $encryption->encrypt($pin, $nonce);

$auth = AuthorizationData::createPin($nonce, $encryptedPin);

// OTP: the code the customer received
$auth = AuthorizationData::createOtp($code);

// AVS: the billing address fields Flutterwave asked for
$auth = AuthorizationData::createAvs([
    'line1' => '123 Main St',
    'city' => 'Dar es Salaam',
    'country' => 'TZ',
]);

$charge = Flutterwave::directCharge()->updateChargeAuthorization(
    chargeId: $charge->id,
    authorizationData: $auth,
);
```

The response is another `DirectChargeData`, so the same status checks apply. In staging, each factory accepts an optional `scenarioKey` so you can force a specific outcome without waiting for a real issuer. It is ignored in production.

## Customers, orders, and the traditional flow

The orchestrator is convenient when you start from a fresh checkout. But plenty of products already have a customer record, or need to charge a saved payment method later. The package exposes that flow too:

```php
$customer = Flutterwave::customers()->create([
    'email' => 'amina@example.com',
    'name' => ['first' => 'Amina', 'last' => 'Mwinyi'],
]);

$method = Flutterwave::payments()->createMethod([
    'customer_id' => $customer->id,
    'type' => 'card',
    // encrypted card details
]);

$charge = Flutterwave::payments()->process([
    'amount' => 45000,
    'currency' => 'TZS',
    'reference' => 'ORDER-' . $order->id,
    'customer_id' => $customer->id,
    'payment_method_id' => $method->id,
    'payment_method_type' => 'card',
    'redirect_url' => route('checkout.callback'),
], function (string $traceId) {
    logger()->info('Charge created', ['trace_id' => $traceId]);
});
```

The callback receives the trace ID as soon as the charge is created, which makes it easy to correlate your logs with Flutterwave's. You can also search customers by email, update them, list saved methods, and check charge status. The Orders API covers merchant-initiated flows: create, retrieve, list, update, void, capture, and an orchestrator variant that creates the order and charge together.

## Webhooks with verification built in

A payment integration is not done until webhooks are boring. The package registers a route at `/webhooks/flutterwave`, verifies the `flutterwave-signature` header against your secret hash, and dispatches a `FlutterwaveWebhookReceived` event. Bad signatures are rejected before your listener runs.

You subscribe like any other Laravel event:

```php
use Gowelle\Flutterwave\Enums\WebhookEventType;
use Gowelle\Flutterwave\Events\FlutterwaveWebhookReceived;
use Illuminate\Support\Facades\Event;

Event::listen(FlutterwaveWebhookReceived::class, function (FlutterwaveWebhookReceived $event) {
    match ($event->getEventTypeEnum()) {
        WebhookEventType::CHARGE_COMPLETED => $this->fulfil($event->getTransactionData()),
        WebhookEventType::TRANSFER_COMPLETED => $this->markPayoutPaid($event->getTransactionData()),
        default => null,
    };
});
```

You can use the raw string (`getEventType()`) or the enum, and helpers like `isPaymentEvent()` and `isSuccessful()` are there when you do not want to enumerate everything. Point your dashboard at `https://yourdomain.com/webhooks/flutterwave` and move on.

## The part nobody warns you about

Here is the scenario that breaks naive integrations. A customer starts a card payment. The charge comes back `requires_action`. They get distracted, close the tab, and come back four minutes later to enter the OTP. Your webhook fires in between. Your support team asks why the order is stuck.

Charge Sessions exist for this. They are database-backed records that follow a charge across authorization steps, linked to your user and payment models, with metadata you control. Turn them on in config:

```php
'charge_sessions' => [
    'enabled' => true,
    'auto_create' => true,
],
```

The package creates a session when a charge is created, updates it when authorization is submitted, and updates it again from webhooks. A polling job is included for charges that outlive the request, and a `flutterwave:cleanup-sessions` command prunes old rows on whatever schedule you choose. You can pick the session back up from anywhere:

```php
use Gowelle\Flutterwave\Models\ChargeSession;

$session = ChargeSession::byRemoteChargeId($charge->id)->first();

$session?->requiresAction();
$session?->isSuccessful();
```

If you have ever built a payments table with a status column and a pile of special cases, this is that table, already modeled.

## Payouts use the same shape

Collecting money is half the job. Transfers cover bank, mobile money, and wallet payouts through the orchestrator, so you do not need to create a recipient first:

```php
use Gowelle\Flutterwave\Data\Transfer\BankTransferRequest;
use Gowelle\Flutterwave\Data\Transfer\MobileMoneyTransferRequest;

// $payout is your local payout record
$bankPayout = Flutterwave::transfers()->bankTransfer(
    new BankTransferRequest(
        amount: 50000,
        sourceCurrency: 'NGN',
        destinationCurrency: 'NGN',
        accountNumber: '0123456789',
        bankCode: '044',
        reference: 'PAYOUT-' . $payout->id,
    )
);

$momoPayout = Flutterwave::transfers()->mobileMoneyTransfer(
    new MobileMoneyTransferRequest(
        amount: 1000,
        sourceCurrency: 'NGN',
        destinationCurrency: 'GHS',
        network: 'MTN',
        phoneNumber: '2339012345678',
        firstName: 'John',
        lastName: 'Doe',
        reference: 'MOMO-' . $payout->id,
    )
);
```

Before sending, resolve the account so a typo does not become a support ticket:

```php
$account = Flutterwave::banks()->resolveAccount('044', '0123456789');

echo $account->accountName;
```

The package handles the different lookup schemas for NGN, USD-on-NGN, and GBP corporate and individual accounts. Failed transfers can be retried, and rates are exposed through the same service.

## The rest of the surface

The same facade reaches refunds, orders, virtual accounts, wallets, chargebacks, fees, settlements, banks, and mobile networks. A few examples:

```php
Flutterwave::orders()->create($payload);                             // array payload
Flutterwave::refunds()->create($refundRequest);                      // CreateRefundRequest
Flutterwave::wallets()->getBalance('NGN');                           // WalletBalanceData
Flutterwave::banks()->createVirtualAccount($virtualAccountRequest);  // CreateVirtualAccountRequestDTO
Flutterwave::settlements()->get($settlementId);                      // SettlementData
```

The package also ships UI components, which is unusual for a payment SDK. There are five Livewire components (payment form, PIN, OTP, status, and saved methods) and Vue equivalents for Inertia apps. They handle client-side encryption and emit events you wire into your own flow:

```blade
<livewire:flutterwave-payment-form
    :amount="45000"
    currency="TZS"
    :customer="['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName]"
    redirect-url="/checkout/callback"
    @payment-success="handleSuccess"
    @authorization-required="handleAuth"
/>
```

UI strings ship in English, Swahili, and French, and the components use scoped `flw-` classes so you can restyle them without fighting specificity.

## Reliability is the default

Most payment bugs are not logic bugs. They are the network being slow, an API being briefly unavailable, or a request being sent twice. The package makes reasonable choices for you:

- The OAuth token is cached and refreshed before it expires, not fetched on every request.
- Failed requests are retried with exponential backoff on 5xx responses, 429 rate limits, and 408 timeouts. The default is three attempts, and it is configurable.
- A local rate limiter keeps you under your Flutterwave quota. The default is 100 requests per minute.
- Mutating requests carry an `X-Idempotency-Key` and an `X-Trace-Id`. The package generates UUIDs if you do not supply your own, and lets you set them per charge.
- Request and response logging is off by default, because payment payloads are sensitive.

None of this removes the need to think about money. It removes the need to reimplement the same plumbing in every project.

Much of the maintenance work has been alignment rather than features. Response shapes change, sandbox behavior differs from production, and a field that was optional becomes required. The package tracks those changes in its changelog and upgrade notes, which is the least glamorous part of a payment SDK and the part that saves you the most time.

## Testing without touching the API

The services go through Laravel's HTTP client, so `Http::fake()` works the way you expect. You can test the full charge flow without a Flutterwave account:

```php
use Gowelle\Flutterwave\Facades\Flutterwave;
use Illuminate\Support\Facades\Http;

it('creates a mobile money charge', function () {
    Http::fake([
        'idp.flutterwave.com/*' => Http::response([
            'access_token' => 'test-token',
            'expires_in' => 3600,
        ]),
        'developersandbox-api.flutterwave.com/*' => Http::response([
            'status' => 'success',
            'data' => [
                'id' => 'dc_123',
                'amount' => 1000,
                'currency' => 'TZS',
                'reference' => 'ORDER-1',
                'status' => 'succeeded',
            ],
        ]),
    ]);

    $charge = Flutterwave::directCharge()->create([
        'amount' => 1000,
        'currency' => 'TZS',
        'reference' => 'ORDER-1',
        'customer' => [
            'email' => 'test@example.com',
            'name' => ['first' => 'Amina', 'last' => 'Mwinyi'],
            'phone_number' => '+255712345678',
        ],
        'payment_method' => [
            'type' => 'mobile_money',
            'mobile_money' => [
                'network' => 'VODACOM',
                'phone_number' => '+255712345678',
            ],
        ],
        'redirect_url' => 'https://example.com/callback',
    ]);

    expect($charge->status->isSuccessful())->toBeTrue();
});
```

Because the response objects are typed, the assertions read like the domain: `status->isSuccessful()`, `nextAction->requiresRedirect()`, `isSettled()`. The package itself is tested with Pest and analysed with PHPStan, and the service contracts are bound in the container if you prefer to inject them instead of using the facade.

## When this is not the right tool

If you are not building on Laravel, use Flutterwave's own SDKs. If all you need is a hosted checkout link, you do not need a charge orchestrator. This package is for teams that want the charge, the authorization flow, the webhook, and the payout record to live inside their Laravel app, with types and tests around them.

## Try it

```bash
composer require gowelle/flutterwave-php
```

The package requires PHP 8.3 or newer and Laravel 11, 12, or 13. It is on [GitHub](https://github.com/gowelle/flutterwave-php) and [Packagist](https://packagist.org/packages/gowelle/flutterwave-php), and the README goes much deeper than this post: every service, every DTO, and the encryption details.

If you ship something with it, I would like to hear which market you are in and what broke first. That is usually where the next release comes from.
