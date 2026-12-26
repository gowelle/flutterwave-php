<?php

declare(strict_types=1);

namespace Gowelle\Flutterwave\Data\Transfer;

use Gowelle\Flutterwave\Enums\TransferAction;
use Gowelle\Flutterwave\Enums\TransferStatus;
use Gowelle\Flutterwave\Enums\TransferType;

/**
 * Response DTO for transfer data from Flutterwave API.
 */
final readonly class TransferData
{
    /**
     * @param  array<string, mixed>|null  $recipient
     * @param  array<string, mixed>|null  $amount
     * @param  array<string, mixed>|null  $meta
     * @param  string|null  $rawStatus  the status in Flutterwave's own word
     * @param  string|null  $proof  the bank's or network's own reference
     * @param  array<string, mixed>|null  $reversal
     */
    public function __construct(
        public string $id,
        public TransferType $type,
        public TransferAction $action,
        public string $reference,
        public TransferStatus $status,
        public string $sourceCurrency,
        public string $destinationCurrency,
        public ?array $amount = null,
        public ?array $recipient = null,
        public ?string $narration = null,
        public ?array $meta = null,
        public ?string $createdAt = null,
        public ?string $rawStatus = null,
        public ?float $fee = null,
        public ?string $feeCurrency = null,
        public ?string $proof = null,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
        public ?array $reversal = null,
    ) {}

    /**
     * Create from Flutterwave API response
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromApi(array $data): self
    {
        $type = TransferType::tryFrom($data['type'] ?? 'bank') ?? TransferType::BANK;
        $action = TransferAction::tryFrom($data['action'] ?? 'instant') ?? TransferAction::INSTANT;
        $rawStatus = isset($data['status']) && \is_string($data['status']) ? $data['status'] : null;
        $failure = isset($data['provider_response']) && \is_array($data['provider_response']) ? $data['provider_response'] : [];

        return new self(
            id: (string) ($data['id'] ?? ''),
            type: $type,
            action: $action,
            reference: $data['reference'] ?? '',
            status: TransferStatus::fromApiResponse($rawStatus ?? ''),
            sourceCurrency: $data['source_currency'] ?? '',
            destinationCurrency: $data['destination_currency'] ?? '',
            amount: isset($data['amount']) && \is_array($data['amount']) ? $data['amount'] : null,
            recipient: isset($data['recipient']) && \is_array($data['recipient']) ? $data['recipient'] : null,
            narration: $data['narration'] ?? null,
            meta: isset($data['meta']) && \is_array($data['meta']) ? $data['meta'] : null,
            createdAt: $data['created_datetime'] ?? $data['created_at'] ?? null,
            rawStatus: $rawStatus,
            fee: isset($data['fee']['value']) ? (float) $data['fee']['value'] : null,
            feeCurrency: $data['fee']['currency'] ?? null,
            proof: isset($data['payment_information']['proof']) ? (string) $data['payment_information']['proof'] : null,
            failureCode: isset($failure['type']) ? (string) $failure['type'] : (isset($failure['code']) ? (string) $failure['code'] : null),
            failureMessage: isset($failure['message']) ? (string) $failure['message'] : null,
            reversal: isset($data['reversal']) && \is_array($data['reversal']) ? $data['reversal'] : null,
        );
    }

    /**
     * Get the transfer amount value
     */
    public function getAmountValue(): ?float
    {
        return isset($this->amount['value']) ? (float) $this->amount['value'] : null;
    }

    /**
     * Check if transfer is successful
     */
    public function isSuccessful(): bool
    {
        return $this->status->isSuccessful();
    }

    /**
     * Check if transfer is pending
     */
    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    /**
     * Check if transfer is in terminal state
     */
    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }

    /**
     * Check if the money had arrived and was then taken back. Flutterwave gives such a transfer the status FAILED.
     */
    public function wasReversed(): bool
    {
        return $this->status === TransferStatus::REVERSED
            || TransferStatus::fromApiResponse((string) ($this->reversal['initial_status'] ?? ''))->isSuccessful();
    }

    /**
     * Convert to array
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'action' => $this->action->value,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'source_currency' => $this->sourceCurrency,
            'destination_currency' => $this->destinationCurrency,
            'amount' => $this->amount,
            'recipient' => $this->recipient,
            'narration' => $this->narration,
            'meta' => $this->meta,
            'created_at' => $this->createdAt,
            'raw_status' => $this->rawStatus,
            'fee' => $this->fee,
            'fee_currency' => $this->feeCurrency,
            'proof' => $this->proof,
            'failure_code' => $this->failureCode,
            'failure_message' => $this->failureMessage,
            'reversal' => $this->reversal,
        ];
    }
}
