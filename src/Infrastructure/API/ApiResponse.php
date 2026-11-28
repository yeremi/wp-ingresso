<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

/**
 * The outcome of one API request: decoded data, or the reason there is none.
 */
final readonly class ApiResponse
{
    /**
     * @param array<array-key, mixed> $data
     */
    private function __construct(
        private array $data,
        private ?ApiFailure $failure,
        private int $status,
        private string $detail,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function success(array $data, int $status): self
    {
        return new self($data, null, $status, '');
    }

    public static function failure(ApiFailure $failure, int $status = 0, string $detail = ''): self
    {
        return new self([], $failure, $status, $detail);
    }

    public function isSuccess(): bool
    {
        return $this->failure === null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    public function getFailure(): ?ApiFailure
    {
        return $this->failure;
    }

    /**
     * The HTTP status, or 0 when there was no response.
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * E.g. the transport error message. Never shown to visitors.
     */
    public function getDetail(): string
    {
        return $this->detail;
    }
}
