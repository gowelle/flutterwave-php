<?php

declare(strict_types=1);

use Gowelle\Flutterwave\Data\Transfer\BankTransferRequest;
use Gowelle\Flutterwave\Data\Transfer\MobileMoneyTransferRequest;
use Gowelle\Flutterwave\Data\Transfer\TransferData;
use Gowelle\Flutterwave\Enums\TransferStatus;
use Gowelle\Flutterwave\Enums\WebhookEventType;
use Gowelle\Flutterwave\Exceptions\FlutterwaveException;
use Gowelle\Flutterwave\Facades\Flutterwave;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** @return array<string, mixed> A transfer as Flutterwave's test system answered on 2026-12-26. */
function transferAnswer(array $with = []): array
{
    return [
        'id' => 'trf_YUiS0TEooV0d9z',
        'type' => 'mobile_money',
        'action' => 'instant',
        'reference' => 'P-TRIAL-ok-ABGJZE7D',
        'status' => 'SUCCESSFUL',
        'source_currency' => 'TZS',
        'destination_currency' => 'TZS',
        'amount' => ['value' => 1000, 'applies_to' => 'destination_currency'],
        'fee' => ['currency' => 'TZS', 'value' => 10],
        'payment_information' => ['proof' => '192542469653360689466324358443'],
        'meta' => [],
        'created_datetime' => '2026-12-26T09:31:54.963Z',
        ...$with,
    ];
}

/** @param  callable(Request): mixed  $answer */
function flutterwaveAnswers(callable $answer): void
{
    Http::fake(fn (Request $request) => str_contains($request->url(), 'openid-connect')
        ? Http::response(['access_token' => 'token', 'expires_in' => 600])
        : $answer($request));
}

function mobileMoney(?string $key = null): MobileMoneyTransferRequest
{
    return new MobileMoneyTransferRequest(1000, 'TZS', 'TZS', 'vodacom', '255744000001', 'Asha', 'Juma', 'P-1042-1-ABCDEF', idempotencyKey: $key);
}

it('never reads a status it does not know as failed', function (string $word, TransferStatus $status, bool $pending, bool $terminal) {
    $read = TransferStatus::fromApiResponse($word);

    expect($read)->toBe($status)
        ->and($read->isPending())->toBe($pending)
        ->and($read->isTerminal())->toBe($terminal)
        ->and($read->isSuccessful())->toBeFalse();
})->with([
    ['INITIATED', TransferStatus::INITIATED, true, false],
    ['CANCELLED', TransferStatus::CANCELLED, false, true],
    ['SOMETHING_NEW', TransferStatus::UNKNOWN, false, false],
    ['', TransferStatus::UNKNOWN, false, false],
    ['FAILED', TransferStatus::FAILED, false, true],
]);

it('says that a transfer without a status is unknown, not new', function () {
    $transfer = TransferData::fromApi(array_diff_key(transferAnswer(), ['status' => null]));

    expect($transfer->status)->toBe(TransferStatus::UNKNOWN)->and($transfer->rawStatus)->toBeNull();
});

it('reads the fee and the proof of one that arrived', function () {
    $transfer = TransferData::fromApi(transferAnswer());

    expect($transfer->isSuccessful())->toBeTrue()
        ->and($transfer->rawStatus)->toBe('SUCCESSFUL')
        ->and($transfer->fee)->toBe(10.0)
        ->and($transfer->feeCurrency)->toBe('TZS')
        ->and($transfer->proof)->toBe('192542469653360689466324358443')
        ->and($transfer->wasReversed())->toBeFalse();
});

it('reads why one failed', function () {
    $transfer = TransferData::fromApi(transferAnswer(['status' => 'FAILED', 'provider_response' => [
        'message' => 'You do not have sufficient balance to complete this transfer.', 'type' => 'insufficient_balance', 'code' => '0307',
    ]]));

    expect($transfer->failureCode)->toBe('insufficient_balance')
        ->and($transfer->failureMessage)->toBe('You do not have sufficient balance to complete this transfer.')
        ->and($transfer->wasReversed())->toBeFalse();
});

it('tells one that was taken back from one that failed', function () {
    $reversal = ['reversal_datetime' => '2026-12-26T09:31:58.334Z', 'initial_status' => 'SUCCESSFUL', 'reconciliation_status' => 'REVERSED', 'reconciliation_type' => 'C'];
    $transfer = TransferData::fromApi(transferAnswer(['status' => 'FAILED', 'reversal' => $reversal]));

    expect($transfer->wasReversed())->toBeTrue()->and($transfer->reversal)->toBe($reversal);
});

it('sends the idempotency key it was given, the same each time, and never in the body', function () {
    flutterwaveAnswers(fn () => Http::response(['status' => 'success', 'message' => 'Transfer created', 'data' => transferAnswer(['status' => 'NEW'])], 201));

    Flutterwave::transfers()->mobileMoneyTransfer(mobileMoney('payouttransferabc123'));
    Flutterwave::transfers()->mobileMoneyTransfer(mobileMoney('payouttransferabc123'));
    Flutterwave::transfers()->bankTransfer(new BankTransferRequest(1000, 'KES', 'KES', '0690000031', '18', 'P-1043-1-ABCDEF', idempotencyKey: 'payouttransferabc124', firstName: 'Asha', lastName: 'Juma'));

    $asked = Http::recorded(fn (Request $request) => str_contains($request->url(), '/direct-transfers'))->map(fn (array $pair) => $pair[0])->values();

    expect($asked->map(fn (Request $request) => $request->header('X-Idempotency-Key')[0])->all())
        ->toBe(['payouttransferabc123', 'payouttransferabc123', 'payouttransferabc124'])
        ->and($asked->every(fn (Request $request) => ! str_contains($request->body(), 'idempotency')))->toBeTrue()
        ->and($asked[2]['payment_instruction']['recipient']['name'])->toBe(['first' => 'Asha', 'last' => 'Juma']);
});

it('asks for a transfer once, also when the answer is an error', function () {
    config(['flutterwave.max_retries' => 3]);
    flutterwaveAnswers(fn () => Http::response(['status' => 'failed'], 500));

    expect(fn () => Flutterwave::transfers()->mobileMoneyTransfer(mobileMoney()))->toThrow(FlutterwaveException::class);
    expect(Http::recorded(fn (Request $request) => str_contains($request->url(), '/direct-transfers')))->toHaveCount(1);
});

it('reads the transfers of some days, a page at a time', function () {
    flutterwaveAnswers(fn (Request $request) => Http::response(['status' => 'success', 'message' => 'Transfers fetched', 'data' => [
        'cursor' => ['limit' => 50, 'total' => 51, 'has_more_items' => ! str_contains($request->url(), 'next='), ...(str_contains($request->url(), 'next=') ? ['previous' => 'one'] : ['next' => 'two'])],
        'transfers' => [transferAnswer()],
    ]]));

    $page = Flutterwave::transfers()->page('2026-12-26', '2026-12-27');
    $last = Flutterwave::transfers()->page('2026-12-26', '2026-12-27', $page->next);

    expect($page->transfers[0]->reference)->toBe('P-TRIAL-ok-ABGJZE7D')
        ->and($page->total)->toBe(51)
        ->and($page->next)->toBe('two')
        ->and($last->next)->toBeNull();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/transfers?from=2026-12-26&to=2026-12-27&size=50'));
});

it('lists transfers in the shape that Flutterwave answers with', function () {
    flutterwaveAnswers(fn () => Http::response(['status' => 'success', 'message' => 'Transfers fetched', 'data' => [
        'cursor' => ['limit' => 10, 'total' => 1, 'has_more_items' => false], 'transfers' => [transferAnswer()],
    ]]));

    expect(Flutterwave::transfers()->list())->toHaveCount(1)->each->toBeInstanceOf(TransferData::class);
});

it('knows the messages about transfers', function (string $event) {
    expect(WebhookEventType::fromString($event)?->isTransferEvent())->toBeTrue();
})->with(['transfer.disburse', 'transfer.reversal', 'transfer.completed']);
