<?php

declare(strict_types=1);

namespace Entropost;

use Entropost\Internal\Fields;

/**
 * A page of the send log, newest first. `$nextCursor` is set when there may be
 * more sends; pass it as the `cursor` filter for the next page.
 */
final class SendPage
{
    /**
     * @param list<Send> $sends
     */
    public function __construct(
        public readonly array $sends,
        public readonly ?string $nextCursor,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_map(Send::fromArray(...), Fields::list($data, 'sends')),
            Fields::optionalString($data, 'next_cursor'),
        );
    }
}
