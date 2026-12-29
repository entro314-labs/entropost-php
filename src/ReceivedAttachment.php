<?php

declare(strict_types=1);

namespace Entropost;

use Entropost\Internal\Fields;

/**
 * A file that came with a received message.
 */
final class ReceivedAttachment
{
    public function __construct(
        public readonly string $id,
        public readonly string $filename,
        public readonly string $contentType,
        public readonly int $sizeBytes,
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
            id: Fields::string($data, 'id'),
            filename: Fields::string($data, 'filename'),
            contentType: Fields::string($data, 'content_type'),
            sizeBytes: Fields::int($data, 'size_bytes'),
        );
    }
}
