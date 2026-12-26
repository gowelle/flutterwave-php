# Changelog

All notable changes to `gowelle/flutterwave-php` will be documented in this file.

## [Unreleased]

## [3.4.1] - 2026-12-26

### Fixed

- **The rate limit blocked steady traffic well under it.** Every request moved the end of the window, so the count only started over after a whole quiet window. The window now ends on time.

## [3.4.0] - 2026-12-26

### Added

- **Asking again for the same transfer**: `BankTransferRequest` and `MobileMoneyTransferRequest` take an optional `idempotencyKey`, sent as `X-Idempotency-Key`. After a lost answer, ask again with the same key and reference and Flutterwave gives the first answer again. It used to be a random key per call.
- **`transfers()->page($from, $to, $next, $size)`** returns a `TransferPage` with `transfers`, `next` and `total`. Flutterwave cannot search by reference, so this is how to find a transfer whose answer was lost.
- **`TransferData`** gains `rawStatus`, `fee`, `feeCurrency`, `proof`, `failureCode`, `failureMessage`, `reversal` and `wasReversed()`. A transfer that arrived and was then taken back has the status FAILED at Flutterwave.
- **`BankTransferRequest`** takes the recipient's `firstName` and `lastName`.
- **`TransferStatus`**: `INITIATED`, `CANCELLED` and `UNKNOWN`. **`WebhookEventType`**: `TRANSFER_DISBURSE` and `TRANSFER_REVERSAL`.

### Fixed

- **A status this package does not know was read as FAILED**, "INITIATED" among them. A transfer under way could look failed and be sent again. It is now `UNKNOWN`, which is neither terminal nor pending: ask Flutterwave again.
- **`transfers()->list()`** read the wrong shape and failed on a real answer. It now returns the newest transfers.

### Changed

- `TransferServiceInterface` gains `page()`. Custom implementations need to add it. A `match` over `TransferStatus` needs the three new cases.

## [3.3.0] - 2026-12-10

### Added

- **Idempotent charge authorization**: `updateChargeAuthorization()` takes an optional third argument, `$idempotencyKey`, sent as `X-Idempotency-Key`. Without it, the key is derived from the charge ID and the exact authorization payload. A retried PIN, OTP or AVS submit (a dropped response, a double tap) then replays at Flutterwave instead of repeating, and a new code gets a new key. It used to be a random key per call.
- **`Support\IdempotencyKey`**: `generate()`, `derive(...$parts)`, `normalize($key)` and `isValid($key)` for keys in Flutterwave's format.

### Fixed

- **`X-Idempotency-Key` format**: Flutterwave accepts only alphanumeric ASCII keys of 12 to 255 characters, but the defaults were UUIDs with hyphens. Generated keys are now hyphen-free UUIDs. Every key passing through `HeaderBuilder` that isn't valid (a UUID, a key with underscores, one too short) is sent as its SHA-256 hex, so the same key given on a retry still maps to the same header.

### Changed

- `DirectChargeServiceInterface::updateChargeAuthorization()` gains the optional `$idempotencyKey` parameter. Custom implementations of the interface need to add it.

## [3.2.3] - 2026-05-09

### Fixed

- **Chargebacks service**: Adjusted the internal `ChargebackApi` typing in `FlutterwaveChargebackService` so PHPStan recognizes endpoint-specific `createFromDto()` and `updateFromDto()` calls without breaking the existing service tests.

## [3.2.2] - 2026-05-09

### Added

- **Chargebacks service**: Added `FlutterwaveChargebackService` and exposed `Flutterwave::chargebacks()` with `list()`, `create()`, `retrieve()`, `get()`, `update()`, `accept()`, and `decline()` helpers.
- **Fees service**: Added `FlutterwaveFeesService` and exposed `Flutterwave::fees()->calculate()` as the public wrapper for the `/fees` endpoint.
- **Bank account resolve DTO variants**: Added explicit request constructors for `NGN`, `USD-NG`, `GBP corporate`, and `GBP individual` account resolution payloads.

### Changed

- **Bank account resolve**: Reworked request building to match Flutterwave’s documented currency-specific payload shapes instead of a flat universal schema.
- **Bank-family headers**: Bank lookup, bank branches, mobile networks, and bank resolve requests now always send trace IDs; `scenario_key` is only forwarded on bank account resolve; idempotency is omitted for bank-family read/resolve calls.
- **Fees API**: Updated the wrapper to require `payment_method` and support optional `card6`, `country`, and `network` query parameters.
- **Virtual accounts**: Added support for `MAD` and `ZAR` currencies and optional `bank_code` on virtual account creation.
- **Chargebacks API**: Updated create/update validation and DTOs to match the current v4 chargebacks contract, including structured create fields and explicit accept/decline update flows.
- **Documentation**: Refreshed README examples for bank resolve, fees, virtual accounts, chargebacks, and charge idempotency behavior.

### Fixed

- **Headers config**: `AbstractHeadersConfig` and `HeaderConfig` now correctly allow APIs that do not require `X-Idempotency-Key`.
- **README/service mismatch**: The previously documented `Flutterwave::chargebacks()` and `Flutterwave::fees()` surfaces are now implemented and tested.

## [3.1.0] - 2026-04-13

### Added

- **Chargebacks API**: New modules `ChargebackApi` and `ChargebackData` offering native interactions for resolving dispute flows.
- **Fees API**: New `FeesApi` handling programmatic fetching of transaction fee limits and thresholds.
- **Transfer Retries**: New `RetryTransferRequest` DTO added for `TransferApi::retry()`.
- **Sender API**: `delete(string $id)` endpoint implemented for transfer senders.

### Changed

- **Rates API**: `list()` method removed and standardized to throw `ApiMethodNotImplementedException`.
- **Direct Charge API**: Removed unsupported verbs from orchestrator mapping; `retrieve()` and `update()` now throw `ApiMethodNotImplementedException`.
- **Customer API**: `CustomerData::phone` structured parsing added returning nested `country_code` and `number` payloads.
- **Validation**: Enforced strict enums on `RefundApi` reasons (`duplicate`, `fraudulent`, `requested_by_customer`, `expired_uncaptured_charge`).
- **Validation**: Adjusted `ChargeApi` bindings loosening `redirect_url` and `order_id` validations and applying `recurring` bindings.
- **Validation**: Adjusted `WalletAccountResolveApi` to accept any provider string, opening resolution beyond `flutterwave`.
- **Banks API**: Fixed missing exception behaviors across `BanksApi`, `BankBranchesApi`, and `BankAccountResolveApi` to uniformly raise `ApiMethodNotImplementedException`.

### Deprecated

- Inline wrapper methods mapped inside `TransferApi` targeting Recipient, Sender, and Rate structures are marked `@deprecated` suggesting use of their standalone counterparts.

## [3.0.0] - 2026-03-22

### Added

- Support for **Laravel 13** (`illuminate/*` `^11.0|^12.0|^13.0`).
- **`ChargeSession`**: Laravel 13 Eloquent class attributes `#[Table]` and `#[Guarded]` for table name, key type, incrementing, and mass assignment.

### Changed

- **Minimum PHP is now `^8.3`** (Laravel 13 and Pest 4 require it; PHP 8.2 is dropped).
- **Development tooling:** Pest 4, `pestphp/pest-plugin-laravel` 4.x, Orchestra Testbench 9 / 10 / 11, `spatie/laravel-package-tools` `^1.93`, PHPStan 2.x.
- **CI:** Test workflow runs on PHP 8.3, 8.4, and 8.5; integration and Pint workflows on PHP 8.3.
- **README:** Requirements updated for PHP 8.3+ and Laravel 11 / 12 / 13.
- Code style (Pint) and PHPStan 2 fixes: customer request DTOs, `PaymentMethodFactory`, `FlutterwavePaymentsService::methods()`, and related tests.

### Upgrade

- Upgrade PHP to 8.3+ before installing this version.
- See `RELEASE_NOTES_v3.0.0.md` for detailed release notes.

## [2.12.0] - 2025-02-02

### Added

- **FlutterwaveBanksService**: `resolveFromDto(BankAccountResolveRequest $request)` – type-safe alternative to `resolveAccount()` for bank account resolution. Matches `BankAccountResolveApi::resolveFromDto()`.

### Changed

- **Customer API v4 alignment** ([customers_create](https://developer.flutterwave.com/reference/customers_create), [customers_put](https://developer.flutterwave.com/reference/customers_put)):
  - Only `email` is required for create/update; `name`, `phone`, and `address` are optional.
  - `phone` is now an object: `{ country_code: string (ISO 3166 alpha-3), number: string (7–10 digits) }` instead of a string `phone_number`.
  - Optional `address` support added to `CreateCustomerRequest` and `UpdateCustomerRequest` (line1, line2, city, state, postal_code, country).
  - `CustomerApi::validateCreateData()` and `validateUpdateData()` relaxed to match v4 (email only required; `phone` object validated when present).
- **FlutterwaveCustomerService**: DTO methods exposed – `createFromDto(CreateCustomerRequest)`, `updateFromDto(string $id, UpdateCustomerRequest)`, `searchFromDto(SearchCustomerRequest)` (previously only on `CustomerApi`).

## [2.11.2] - 2026-02-01

### Fixed

- Use `config('flutterwave.*')` for credentials so they match the published config file (fixes invalid client ID when using published config). Thanks to laurenttandika.

## [2.11.1] - 2026-01-16

### Security

- Updated `happy-dom` to v20.3.0 to resolve security vulnerabilities found in `npm audit`.

## [2.9.0] - 2025-12-20

### Added

- **Localization Support**: Built-in translation support for English (en), Swahili (sw), and French (fr):
  - Dynamic labels for all Vue components via `labels` prop
  - Livewire component translations using Laravel's localization system
  - Publishable translation files for customization

## [2.8.0] - 2025-12-20

### Added

- **Livewire UI Components**: Pre-built payment UI components for Laravel Livewire applications:
  - `flutterwave-payment-form` - Complete card payment form with client-side encryption
  - `flutterwave-pin-input` - Secure PIN authorization input with masked fields
  - `flutterwave-otp-input` - OTP verification with resend countdown timer
  - `flutterwave-payment-status` - Real-time payment status display with polling
  - `flutterwave-payment-methods` - Manage saved payment methods listing

- **Vue/Inertia UI Components**: TypeScript Vue 3 components with Composition API:
  - `PaymentForm.vue` - Card payment form with encryption composable
  - `PinInput.vue` - PIN input with auto-focus and auto-submit
  - `OtpInput.vue` - OTP verification with countdown
  - `PaymentStatus.vue` - Status polling and display
  - `PaymentMethods.vue` - Saved payment methods management

- **Client-Side Encryption Utilities**: JavaScript/TypeScript utilities for secure card data handling:
  - `encryptCardData()` - AES-256-GCM card encryption
  - `encryptPin()` - PIN encryption for authorization
  - `detectCardBrand()` - Card brand detection from number
  - `generateNonce()` - Cryptographic nonce generation

- **Vue Composable**: `useFlutterwave()` composable for Vue 3 applications:
  - Reactive payment state management
  - Card encryption integration
  - Payment flow handling

- **TypeScript Types**: Complete type definitions (`types.ts`) for Vue components:
  - Component props interfaces
  - API response types
  - Event emitter types

- **Comprehensive Tests**:
  - 46 Livewire component tests (87 assertions)
  - 41 Vue component tests with Vitest

  - 41 Vue component tests with Vitest

### Improved

- **Service Provider**: Automatic Livewire component registration when Livewire is installed
- **Developer Experience**: Client-side encryption eliminates need for server-side card handling

### Usage

**Livewire (Blade):**
```php
<livewire:flutterwave-payment-form
    :amount="10000"
    currency="TZS"
    :customer="['email' => 'user@example.com']"
    @payment-success="handleSuccess"
/>
```

**Vue/Inertia:**
```vue
<script setup>
import { PaymentForm } from '@/vendor/flutterwave';
</script>

<template>
  <PaymentForm
    :amount="10000"
    currency="TZS"
    :encryption-key="encryptionKey"
    @success="handleSuccess"
  />
</template>
```

### Publishing Assets

```bash
# Publish Livewire views
php artisan vendor:publish --tag=flutterwave-views

# Publish Vue components
php artisan vendor:publish --tag=flutterwave-vue
```

## [2.7.0] - 2025-12-17


### Added

- **Virtual Account Integration into Banks Service**: VirtualAccount operations now integrated into `FlutterwaveBanksService` for unified banking experience:
  
  - `createVirtualAccount(CreateVirtualAccountRequestDTO $request)` - Create virtual accounts using type-safe DTO
  - `retrieveVirtualAccount(string $id)` - Retrieve virtual account details
  - `listVirtualAccounts()` - List all virtual accounts
  - `listVirtualAccountsWithParams(ListVirtualAccountsParamsDTO $params)` - List with pagination and filtering using DTO
  - `updateVirtualAccount(string $id, UpdateVirtualAccountRequestDTO $request)` - Update virtual account using DTO

- **New DTO**: `ListVirtualAccountsParamsDTO` for type-safe virtual account query parameters:
  - `from` - Start date filter (ISO 8601 format)
  - `to` - End date filter (ISO 8601 format)
  - `page` - Page number (min: 1)
  - `size` - Page size (10-50)
  - `reference` - Filter by transaction reference

### Improved

- **Unified Banking Interface**: All bank-related operations (banks, branches, account resolution, virtual accounts) now accessible through single `Flutterwave::banks()` facade
- **Type Safety**: Virtual account operations now use DTOs exclusively, eliminating array-based parameters
- **Developer Experience**: Consistent API across all banking operations with full IDE autocomplete support
- **Backward Compatibility**: Existing VirtualAccount API classes remain functional for direct usage

### Usage Example

**Before (direct API usage):**
```php
use Gowelle\Flutterwave\Infrastructure\FlutterwaveApi;

$api = app(\Gowelle\Flutterwave\FlutterwaveApiProvider::class)->useApi(
    FlutterwaveApi::VIRTUAL_ACCOUNT,
    $accessToken,
    $headers
);

$account = $api->create([
    'reference' => 'ref-123',
    'customer_id' => 'cus_123',
    'amount' => 0,
    'currency' => 'NGN',
    'account_type' => 'static',
]);
```

**After (unified service with DTOs):**
```php
use Gowelle\Flutterwave\Facades\Flutterwave;
use Gowelle\Flutterwave\Data\VirtualAccount\CreateVirtualAccountRequestDTO;
use Gowelle\Flutterwave\Enums\VirtualAccountCurrency;
use Gowelle\Flutterwave\Enums\VirtualAccountType;

$request = new CreateVirtualAccountRequestDTO(
    reference: 'ref-123',
    customerId: 'cus_123',
    amount: 0,
    currency: VirtualAccountCurrency::NGN,
    accountType: VirtualAccountType::STATIC,
);

$account = Flutterwave::banks()->createVirtualAccount($request);
```

## [2.6.0] - 2025-12-17

### Added

- **Enhanced DirectChargeData DTO**: Added missing response fields for complete API coverage:
  - `fees` (float) - Transaction fees charged by Flutterwave
  - `description` (string) - Charge description
  - `disputed` (boolean) - Dispute status flag
  - `settled` (boolean) - Settlement status flag
  - `settlementId` (string) - Settlement reference ID
  - `billingDetails` (array) - Structured billing information from API response

- **New Helper Methods** for DirectChargeData:
  - `isDisputed()` - Check if charge is disputed
  - `isSettled()` - Check if charge is settled
  - `getBillingEmail()` - Get billing email from billing details

- **Request DTO for Direct Charge API**: Type-safe request DTO following v2.5.0 pattern:
  - `CreateDirectChargeRequest` - Typed DTO for direct charge creation with `amount`, `currency`, `reference`, `customer`, `paymentMethod`, `redirectUrl`, `meta`
  - Static `make()` factory method for convenient instantiation
  - `toApiPayload()` method for API request conversion

- **New Service Methods**:
  - `createFromDto(CreateDirectChargeRequest $request)` - Type-safe charge creation using DTO
  - `retrieve(string $id)` - Retrieve full charge data (alias for getting complete DirectChargeData instead of just status)

### Improved

- **Type Safety**: Direct Charge API now has complete DTO support matching Customer, Order, and Banks APIs (v2.5.0)
- **Settlement Tracking**: New fields enable tracking of settlement status and IDs
- **Dispute Management**: New fields support dispute detection and handling
- **Backward Compatibility**: All existing array-based methods remain functional

### Usage Example

**Before (array-based, still supported):**
```php
$charge = Flutterwave::directCharge()->create([
    'amount' => 10000,
    'currency' => 'NGN',
    'reference' => 'ORDER-123',
    'customer' => ['email' => 'user@example.com', 'name' => 'John Doe'],
    'payment_method' => ['type' => 'card', ...],
]);
```

**After (typed DTO):**
```php
use Gowelle\Flutterwave\Data\DirectCharge\CreateDirectChargeRequest;

$request = CreateDirectChargeRequest::make(
    amount: 10000,
    currency: 'NGN',
    reference: 'ORDER-123',
    customer: ['email' => 'user@example.com', 'name' => 'John Doe'],
    paymentMethod: ['type' => 'card', ...],
);
$charge = Flutterwave::directCharge()->createFromDto($request);

// Access new fields
echo $charge->fees;          // Transaction fees
echo $charge->settlementId;  // Settlement ID
$charge->isSettled();        // Check settlement status
$charge->isDisputed();       // Check dispute status
```

## [2.5.0] - 2025-12-16

### Added

- **Request DTOs for Customer API**: Type-safe request DTOs for customer operations:

  - `CreateCustomerRequest` - Typed DTO for customer creation with `email`, optional `firstName`, `lastName`, `phone` (object: `country_code`, `number`), `middleName`, `address` (v4-aligned)
  - `UpdateCustomerRequest` - Typed DTO for customer updates
  - `SearchCustomerRequest` - Typed DTO for customer search with optional email filter
  - New `CustomerApi` methods: `createFromDto()`, `updateFromDto()`, `searchFromDto()`

- **Request DTOs for Order API**: Type-safe request DTOs for order operations:

  - `CreateOrderRequest` - Typed DTO with nested customer/items support and static `make()` factory method
  - `UpdateOrderRequest` - Typed DTO for order updates with optional fields
  - New `OrderApi` methods: `createFromDto()`, `updateFromDto()`

- **Request DTOs for Banks API**: Type-safe request DTO for bank account resolution:

  - `BankAccountResolveRequest` - Typed DTO for bank account lookup with default NGN currency
  - New `BankAccountResolveApi` method: `resolveFromDto()`

- **Comprehensive Unit Tests**:
  - `CreateCustomerRequestTest` - Tests for customer creation DTO
  - `UpdateCustomerRequestTest` - Tests for customer update DTO
  - `SearchCustomerRequestTest` - Tests for customer search DTO
  - `CreateOrderRequestTest` - Tests for order creation DTO with factory method
  - `UpdateOrderRequestTest` - Tests for order update DTO
  - `BankAccountResolveRequestTest` - Tests for bank resolution DTO

### Improved

- **Backward Compatibility**: All existing array-based methods remain functional
- **Type Safety**: Full PHP 8.2 readonly properties and strict typing for all new DTOs
- **IDE Support**: Better autocomplete and type hints through typed properties

### Usage Example

**Before (raw arrays):**

```php
$api->create([
    'email' => 'john@example.com',
    'name' => ['first' => 'John', 'last' => 'Doe'],
    'phone' => ['country_code' => 'TZA', 'number' => '712345678'],
]);
```

**After (typed DTO):**

```php
use Gowelle\Flutterwave\Data\Customer\CreateCustomerRequest;

$request = new CreateCustomerRequest(
    email: 'john@example.com',
    firstName: 'John',
    lastName: 'Doe',
    phone: ['country_code' => 'TZA', 'number' => '712345678'],
);
$api->createFromDto($request);
```

## [2.4.0] - 2025-12-16

### Added

- **Wallets API**: Complete support for Flutterwave v4 Wallets API:

  - `resolveAccount(string $provider, string $identifier)` - Verify wallet account information
  - `getStatement(array $params)` - Retrieve wallet transaction statement with pagination
  - `getBalance(string $currency)` - Fetch available balance for a specific currency
  - `getBalances()` - Fetch available balances for all currencies

- **Wallet API Classes**:

  - `WalletAccountResolveApi` - POST endpoint for wallet account lookup
  - `WalletStatementApi` - GET endpoint for wallet statement retrieval with query parameters
  - `WalletBalanceApi` - GET endpoint for single currency balance (path parameter)
  - `WalletBalancesApi` - GET endpoint for multiple currency balances

- **Wallet Data Transfer Objects**:

  - `WalletAccountResolveData` - Response DTO with provider, identifier, and name
  - `WalletStatementData` - Response DTO with cursor pagination and transactions array
  - `WalletStatementCursor` - Pagination cursor DTO with next, previous, limit, total, and hasMoreItems
  - `WalletBalanceData` - Response DTO with currency and available balance
  - `WalletStatementRequest` - Request DTO for statement query parameters (optional)

- **Wallet Service**:

  - `FlutterwaveWalletService` - High-level service for all wallet operations
  - Registered in service provider with `wallets()` facade method
  - Full error handling and type-safe DTOs

- **Comprehensive Tests**:

  - 4 API test files covering all wallet endpoints (25 tests)
  - 1 service test file with 8 tests for FlutterwaveWalletService
  - 4 data test files for all wallet DTOs (18 tests)
  - 43 total passing tests with 169 assertions

### Improved

- **API Provider**: Updated `FlutterwaveApi` enum with 4 new wallet API cases:
  - `WALLET_ACCOUNT_RESOLVE` - `/wallets/account-resolve`
  - `WALLET_STATEMENT` - `/wallets/statement`
  - `WALLET_BALANCE` - `/wallets/balances/{currency}`
  - `WALLET_BALANCES` - `/wallets/balances`
- **Type Safety**: Full PHP 8.2 readonly properties and strict typing for wallet operations
- **Error Handling**: Comprehensive exception handling with user-friendly error messages
- **Validation**: Built-in validation for all request parameters (currency format, size limits, date formats)

### Features

- **Wallet Account Resolution**: Verify wallet account details by provider and identifier
- **Transaction Statements**: Retrieve paginated wallet statements with date range filtering
- **Balance Queries**: Fetch single or multiple currency balances
- **Cursor Pagination**: Full support for cursor-based pagination in statements
- **Query Parameters**: Support for size, from, to, next, and previous parameters
- **Type-Safe DTOs**: All responses wrapped in type-safe data transfer objects

## [2.3.0] - 2025-12-16

### Added

- **Virtual Accounts API**: Complete support for Flutterwave v4 Virtual Accounts API:

  - `list()` - List all virtual accounts with pagination and date filtering
  - `listWithParams(array $params)` - Advanced listing with custom parameters (page, size, from, to, reference)
  - `create(array $data)` - Create static or dynamic virtual accounts
  - `retrieve(string $id)` - Get virtual account details
  - `update(string $id, array $data)` - Update account status or BVN

- **Virtual Account Enums**:

  - `VirtualAccountStatus` - Account status (active, inactive) with helper methods
  - `VirtualAccountType` - Account type (static, dynamic) with helper methods
  - `VirtualAccountCurrency` - Supported currencies (NGN, GHS, EGP, KES) with conversion methods
  - `VirtualAccountUpdateAction` - Update actions (update_bvn, update_status) with helper methods

- **Virtual Account DTOs**:

  - `VirtualAccountData` - Response DTO with helper methods (`isActive()`, `isStatic()`, `isExpired()`)
  - `CreateVirtualAccountRequestDTO` - Type-safe request DTO for account creation with validation
  - `UpdateVirtualAccountRequestDTO` - Type-safe request DTO for account updates with validation

- **Comprehensive Tests**:

  - 12 unit tests for VirtualAccountApi (listing, creation, validation, error handling)
  - 16 unit tests for Virtual Account DTOs and data transformation
  - 28 total passing tests validating complete Virtual Accounts workflow

### Improved

- **API Provider**: Updated `FlutterwaveApi` enum and `FlutterwaveApiProvider` to support virtual accounts
- **Type Safety**: Full PHP 8.2 readonly properties and strict typing for virtual account operations

### Features

- **Multi-Currency Support**: NGN, GHS, EGP (with customer account number), KES (with customer account number)
- **Account Types**: Static accounts (permanent, reusable) and Dynamic accounts (temporary, expiring)
- **Advanced Filtering**: List accounts by date range, reference, pagination
- **Validation**: Built-in validation for all request parameters (reference length, currency-specific requirements, expiry ranges)
- **Status Management**: Activate/deactivate accounts with BVN updates
- **Metadata Storage**: Custom metadata support on all operations

## [2.2.0] - 2025-12-16

### Breaking Changes

- **Refund Service API Rewrite**: The Refund Service now uses typed DTOs:
  - `create()` method now requires `CreateRefundRequest` DTO instead of raw array
  - `list()` method now accepts optional `ListRefundsRequest` DTO for pagination/filtering
  - See migration examples below

### Added

- **Card Encryption Service**: New `EncryptionService` for secure card payments:

  - AES-256-GCM encryption as required by Flutterwave v4 API
  - `encrypt(string $data, string $nonce)` - Encrypt arbitrary data
  - `encryptCardData(array $card)` - Encrypt card number, expiry, CVV with shared nonce
  - `generateNonce()` - Generate random 12-character nonces
  - Automatic validation of encryption keys and card data formats

- **Enhanced ChargeRequestBuilder**: Fluent builder now supports direct charge with encryption:

  - `card(cardNumber, expiryMonth, expiryYear, cvv, billingAddress)` - Set encrypted card payment
  - `mobileMoney(network, phoneNumber)` - Set mobile money payment
  - `bankAccount(accountNumber, bankCode)` - Set bank account payment
  - `idempotencyKey(key)` - Set request deduplication key
  - `traceId(id)` - Set request tracking ID
  - `scenarioKey(key)` - Set test scenario key
  - `userId(id)` / `paymentId(id)` - Set charge session tracking IDs
  - `build()` now returns `DirectChargeRequestDTO` instead of raw array
  - `buildArray()` available for backwards compatibility

- **Refund Request DTOs**:

  - `CreateRefundRequest` - Type-safe refund creation with amount, chargeId, reason, meta
  - `ListRefundsRequest` - Pagination and date filtering for refund listings

- **New Enums**:

  - `RefundReason` - duplicate, fraudulent, requested_by_customer, expired_uncaptured_charge
  - `RefundStatus` - new, pending, succeeded, failed (with helper methods)

- **New Exception**: `EncryptionException` for encryption-related errors:

  - `missingEncryptionKey()` - When encryption key is not configured
  - `invalidEncryptionKey()` - When key format is invalid
  - `invalidNonce()` - When nonce length is incorrect
  - `encryptionFailed()` - When OpenSSL encryption fails
  - `invalidCardData()` - When card data validation fails

- **New DTO**: `DirectChargeRequestDTO` for type-safe direct charge requests

### Improved

- **RefundData**: Now includes `status` as `RefundStatus` enum with helper methods:

  - `isSuccessful()` - Check if refund completed successfully
  - `isPending()` - Check if refund is still processing
  - `isTerminal()` - Check if refund reached final state

- **Refund List Filtering**: `list()` now supports pagination and date range filtering via `ListRefundsRequest`

### Migration from v2.1.x

**Refund Creation - Before (v2.1.x):**

```php
$refund = Flutterwave::refunds()->create([
    'charge_id' => 'charge-123',
    'amount' => 500,
    'reason' => 'Customer requested refund',
]);
```

**Refund Creation - After (v2.2.0):**

```php
use Gowelle\Flutterwave\Data\Refund\CreateRefundRequest;
use Gowelle\Flutterwave\Enums\RefundReason;

$refund = Flutterwave::refunds()->create(
    new CreateRefundRequest(
        amount: 500.00,
        chargeId: 'charge-123',
        reason: RefundReason::REQUESTED_BY_CUSTOMER,
    )
);
```

**Card Charge - Before (v2.1.x):**

```php
$request = ChargeRequestBuilder::create('ref-123')
    ->amount(1000, 'NGN')
    ->customer('user@example.com', 'John', 'Doe')
    ->redirectUrl('https://example.com/callback')
    ->build(); // Returns array

// Manual encryption required
```

**Card Charge - After (v2.2.0):**

```php
$request = ChargeRequestBuilder::create('ref-123')
    ->amount(1000, 'NGN')
    ->customer('user@example.com', 'John', 'Doe')
    ->redirectUrl('https://example.com/callback')
    ->card('4111111111111111', '12', '25', '123') // Auto-encrypted
    ->build(); // Returns DirectChargeRequestDTO
```

## [2.1.1] - 2025-12-16

### Added

- **Transfer Testing with Scenario Keys**: Improved integration test reliability using Flutterwave's X-Scenario-Key header:

  - `TransferScenario` enum with all 23 available transfer test scenarios (successful, insufficient_balance, invalid_currency, etc.)
  - Support for scenario keys in transfer request DTOs via `scenarioKey` parameter
  - Deterministic transfer execution tests using `scenario:successful`
  - Comprehensive failure scenario tests for error handling validation

- **Context-Aware Default Scenario Keys**: Transfer operations now use appropriate default scenario keys:
  - Transfer endpoints default to `scenario:successful` for deterministic testing
  - Recipient/Sender endpoints use no scenario key (not supported by API)
  - Charge endpoints continue using `scenario:auth_redirect`

### Improved

- **Header Configuration**: Enhanced header handling to support nullable scenario keys:
  - `AbstractHeadersConfig` now properly handles null scenario keys
  - `HeaderConfig` supports optional scenario keys for endpoints that don't require them
  - Headers are only included when values are present (cleaner HTTP requests)

### Fixed

- Fixed integration tests that were failing due to missing X-Scenario-Key header in recipient/sender operations
- Recipient creation tests now pass consistently in staging environment
- Transfer execution tests work reliably with deterministic scenario key responses

## [2.1.0] - 2025-12-16

### Breaking Changes

- **Transfer API Rewrite**: The entire Transfer API has been rewritten with correct endpoint handling:
  - Old methods using raw arrays are replaced with typed DTOs
  - `create()` method now requires `CreateTransferRequest` DTO
  - Old `TransferData` DTO moved to `Gowelle\Flutterwave\Data\Transfer\TransferData`
  - See migration examples below

### Added

- **Direct Transfer Orchestrator**: New methods for inline recipient creation:

  - `bankTransfer(BankTransferRequest)` - Bank account transfers
  - `mobileMoneyTransfer(MobileMoneyTransferRequest)` - Mobile money transfers
  - `walletTransfer(WalletTransferRequest)` - Flutterwave wallet transfers

- **Transfer Recipients**: Full CRUD support:

  - `createRecipient(CreateRecipientRequest)` - Create recipient
  - `getRecipient(string $id)` - Get recipient by ID
  - `listRecipients()` - List all recipients
  - `deleteRecipient(string $id)` - Delete recipient

- **Transfer Senders**: Sender management:

  - `createSender(CreateSenderRequest)` - Create sender
  - `getSender(string $id)` - Get sender by ID
  - `listSenders()` - List all senders

- **Transfer Rates**: Currency conversion rates:

  - `getRate(GetRateRequest)` - Get rate for currency pair
  - `listRates()` - List available rates

- **New Enums**:

  - `TransferAction` - instant, deferred, scheduled
  - `TransferType` - bank, mobile_money, wallet
  - `TransferStatus` - NEW, PENDING, SUCCEEDED, FAILED, etc.

- **New Interface**: `TransferServiceInterface` for dependency injection

### Migration from v2.0.x

**Before (v2.0.x - incorrect):**

```php
$transfer = Flutterwave::transfers()->create([
    'account_bank' => '044',
    'account_number' => '0123456789',
    'amount' => 5000,
    // ...
]);
```

**After (v2.1.0 - correct):**

```php
use Gowelle\Flutterwave\Data\Transfer\BankTransferRequest;

$transfer = Flutterwave::transfers()->bankTransfer(
    new BankTransferRequest(
        amount: 5000,
        sourceCurrency: 'NGN',
        destinationCurrency: 'NGN',
        accountNumber: '0123456789',
        bankCode: '044',
        reference: 'PAYOUT-' . uniqid(),
    )
);
```

## [2.0.0] - 2025-12-11

### Breaking Changes

- **Event Renaming**: Events renamed for consistency with package naming convention:

  - `DirectChargeCreated` → `FlutterwaveChargeCreated`
  - `DirectChargeUpdated` → `FlutterwaveChargeUpdated`
  - See [UPGRADE.md](UPGRADE.md) for migration guide

- **PaymentsService Return Types**: Methods now return proper DTOs instead of `ApiResponse`:
  - `methods()` → `PaymentMethodData[]`
  - `createMethod()` → `PaymentMethodData`
  - `getMethod()` → `?PaymentMethodData`
  - `process()` → `ChargeData`

### Added

- **Service Interfaces**: New contracts for better dependency injection and testing:

  - `DirectChargeServiceInterface`
  - `CustomerServiceInterface`
  - `PaymentsServiceInterface`

- **Artisan Command**: `php artisan flutterwave:verify` to test API credentials

- **Configuration Options**:

  - `encryption_key` - For encrypting sensitive card data
  - `debug` - Enable detailed API request/response logging (development only)

- **Developer Experience**:
  - `@example` annotations added to key service methods
  - Comprehensive UPGRADE.md migration guide

### Improved

- **Dependency Injection**: `FlutterwaveBaseService` now receives `FlutterwaveApiProvider` via constructor injection (no more `app()` helper calls)
- **Static Analysis**: PHPStan upgraded from level 5 to level 6 with 0 errors
- **Test Coverage**: Added 30+ new tests covering DTOs, exceptions, models, and integration flows

## [1.0.6] - 2025-12-10

### Added

- Added `DirectChargeApi` to `FlutterwaveApiProvider` for direct charge orchestrator support
- Direct charge API can now be instantiated via the provider using `FlutterwaveApi::DIRECT_CHARGE`

### Improved

- Enhanced exception messages in `FlutterwaveApiProvider` for better debugging
  - Invalid API errors now include the attempted API value
  - Separated `ValidationException` handling for header configuration issues
  - More descriptive messages for API initialization failures
  - Exception chaining preserved for full debugging context

### Fixed

- Fixed PHPStan error: Removed unreachable `default` case in match statement
- Removed unused `InvalidApiException` import

## [1.0.4] - 2025-01-27

### Fixed

- Fixed migration publishing error by adding missing `.stub` file for `create_flutterwave_charge_sessions_table` migration
- Migration publishing now works correctly when using `php artisan vendor:publish --tag="flutterwave-migrations"`

## [1.0.3] - 2025-01-27

### Fixed

- Fixed webhook route registration issue that caused 404 errors in tests
- Added proper exception handling in webhook route to return 500 status codes for verification failures
- Webhook route now always registers regardless of config state (config has default value)

## [1.0.2] - 2025-01-27

### Changed

- Refactored `FlutterwaveServiceProvider` to extend `PackageServiceProvider` from `spatie/laravel-package-tools`
- Updated config, migration, and command registration to use package tools fluent API
- Improved service provider structure and maintainability

### Added

- Added `spatie/laravel-package-tools` as a dependency for better package management

## [1.0.1] - 2025-01-27

### Added

- Laravel 12 support alongside Laravel 11

## [1.0.0] - 2025-11-23

### Added

- Initial release of gowelle/flutterwave-php
- Support for Flutterwave v4 API
- Payment processing and direct charge flow
- Customer management
- Bank operations and mobile money support
- Refunds API with full CRUD operations
- Transfers/Payouts API
- Settlements API (read-only)
- Automatic retry with exponential backoff
- Rate limiting with configurable thresholds
- Comprehensive error handling with user-friendly messages
- Webhook signature verification
- Support for idempotency keys and trace IDs
- Full test suite with Pest framework
- Static analysis with PHPStan
- Code style enforcement with Laravel Pint

### Technical Features

- Strict PHP 8.2+ typing
- PSR-12 compliant code style
- Database migrations for charge session tracking
- Service provider for easy Laravel integration
- Facade for convenient access to services
- Comprehensive configuration options
- Retry logic with exponential backoff
- Rate limiting per API endpoint
- Support for both staging and production environments

### Breaking Changes

None - initial release.
