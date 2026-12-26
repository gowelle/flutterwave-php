<?php

declare(strict_types=1);

namespace Gowelle\Flutterwave\Data\Transfer;

/**
 * Some transfers, newest first, and where the next ones start.
 */
final readonly class TransferPage
{
    /**
     * @param  list<TransferData>  $transfers
     * @param  string|null  $next  give this to read the next page; null when there is none
     */
    public function __construct(
        public array $transfers,
        public ?string $next,
        public int $total,
    ) {}

    /**
     * Create from the data of a Flutterwave API response
     */
    public static function fromApi(mixed $data): self
    {
        $data = \is_array($data) ? $data : [];
        $transfers = $data['transfers'] ?? (array_is_list($data) ? $data : []);
        $cursor = $data['cursor'] ?? [];
        $more = $cursor['has_more_items'] ?? isset($cursor['next']);

        return new self(
            transfers: array_values(array_map(TransferData::fromApi(...), $transfers)),
            next: $more && isset($cursor['next']) ? (string) $cursor['next'] : null,
            total: (int) ($cursor['total'] ?? \count($transfers)),
        );
    }
}
