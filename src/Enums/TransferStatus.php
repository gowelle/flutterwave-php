<?php

declare(strict_types=1);

namespace Gowelle\Flutterwave\Enums;

/**
 * Transfer status for Flutterwave transfers.
 *
 * Represents the current state of a transfer.
 */
enum TransferStatus: string
{
    /**
     * Transfer created, not yet processed
     */
    case NEW = 'NEW';

    /**
     * Transfer is being processed
     */
    case PENDING = 'PENDING';

    /**
     * Transfer is in progress
     */
    case PROCESSING = 'PROCESSING';

    /**
     * Transfer handed to the bank or network
     */
    case INITIATED = 'INITIATED';

    /**
     * Transfer completed successfully
     */
    case SUCCEEDED = 'SUCCEEDED';

    /**
     * Transfer failed
     */
    case FAILED = 'FAILED';

    /**
     * Transfer was reversed
     */
    case REVERSED = 'REVERSED';

    /**
     * Transfer was cancelled before any money left
     */
    case CANCELLED = 'CANCELLED';

    /**
     * A status this package does not know. The transfer may well be under way,
     * so it is not terminal: ask Flutterwave again, and never send the money anew.
     */
    case UNKNOWN = 'UNKNOWN';

    /**
     * Create from Flutterwave API response status
     */
    public static function fromApiResponse(string $status): self
    {
        return match (mb_strtoupper($status)) {
            'NEW' => self::NEW,
            'PENDING' => self::PENDING,
            'PROCESSING' => self::PROCESSING,
            'INITIATED' => self::INITIATED,
            'SUCCEEDED', 'SUCCESSFUL', 'SUCCESS', 'COMPLETED' => self::SUCCEEDED,
            'FAILED', 'DECLINED' => self::FAILED,
            'REVERSED' => self::REVERSED,
            'CANCELLED', 'CANCELED' => self::CANCELLED,
            default => self::UNKNOWN,
        };
    }

    /**
     * Check if transfer is in a terminal state
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::SUCCEEDED,
            self::FAILED,
            self::REVERSED,
            self::CANCELLED => true,
            self::NEW,
            self::PENDING,
            self::PROCESSING,
            self::INITIATED,
            self::UNKNOWN => false,
        };
    }

    /**
     * Check if transfer is successful
     */
    public function isSuccessful(): bool
    {
        return $this === self::SUCCEEDED;
    }

    /**
     * Check if Flutterwave is still working on the transfer
     */
    public function isPending(): bool
    {
        return \in_array($this, [self::NEW, self::PENDING, self::PROCESSING, self::INITIATED], true);
    }
}
