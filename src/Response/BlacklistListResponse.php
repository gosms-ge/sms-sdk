<?php

declare(strict_types=1);

namespace GoSmsGe\SmsSDK\Response;

final class BlacklistListResponse
{
    /** @var bool */
    public $success;

    /** @var BlacklistListItem[] Ordered by updatedAt, then id */
    public $items = [];

    /** @var string Cursor for the next page; empty string when this is the last page */
    public $nextCursor;

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = new self();
        $response->success    = (bool) ($data['success'] ?? false);
        $response->items      = array_map(
            [BlacklistListItem::class, 'fromArray'],
            $data['items'] ?? []
        );
        $response->nextCursor = (string) ($data['nextCursor'] ?? '');

        return $response;
    }

    public function hasMore(): bool
    {
        return $this->nextCursor !== '';
    }
}
