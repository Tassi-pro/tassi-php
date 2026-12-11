<?php

declare(strict_types=1);

namespace Tassi\Exception;

class ApiException extends TassiException
{

    public function __construct(

        string $message,
        private readonly int $statusCode,
        private readonly array $messages = [],
        private readonly array $errors = [],
        private readonly ?string $model = null,
        private readonly string $responseBody = "",
    ) {
        parent::__construct($message, $statusCode);
    }

    /**
     * @param bool $withIdempotencyKey True when the request carried an Idempotency-Key:
     *                                 a 409 then means "same key still in progress".
     */
    public static function fromResponse(int $statusCode, string $body, bool $withIdempotencyKey = false): self
    {
        $messages = [];
        $errors = [];
        $model = null;

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if (is_array($data)) {
            $raw = $data['message'] ?? null;
            if (is_string($raw)) {
                $messages = [$raw];
            } elseif (is_array($raw)) {
                $messages = array_values(array_map('strval', array_filter($raw, 'is_scalar')));
            }
            $errors = is_array($data['errors'] ?? null) ? $data['errors'] : [];
            $model = is_string($data['model'] ?? null) ? $data['model'] : null;
        }

        $summary = $messages !== []
            ? implode('; ', $messages)
            : sprintf('HTTP error %d returned by the Tassi API', $statusCode);
        // The details carry the real reason: "Package invalid" alone says nothing.
        $details = self::errorDetails($errors);
        $message = $details !== [] ? $summary . ': ' . implode('; ', $details) : $summary;

        $class = match (true) {
            $statusCode === 400 => InvalidRequestException::class,
            $statusCode === 401 => AuthenticationException::class,
            $statusCode === 403 => PermissionException::class,
            $statusCode === 404 => NotFoundException::class,
            $statusCode === 409 => $withIdempotencyKey ? IdempotencyException::class : ConflictException::class,
            $statusCode === 422 => UnprocessableEntityException::class,
            $statusCode === 429 => RateLimitException::class,
            $statusCode >= 500 => ServerException::class,
            default => self::class,
        };

        return new $class(
            message: $message,
            statusCode: $statusCode,
            messages: $messages,
            errors: $errors,
            model: $model,
            responseBody: $body,
        );
    }

    /** True when the same request may succeed later: rate limit, server error, idempotency key in progress. */
    public function isTemporary(): bool
    {
        return $this->statusCode === 429
            || $this->statusCode >= 500
            || $this instanceof IdempotencyException;
    }

    /**
     * {base: ["a"], weight: ["b"]} becomes ["a", "weight: b"].
     *
     * @param array<mixed> $errors
     *
     * @return list<string>
     */
    private static function errorDetails(array $errors): array
    {
        $details = [];
        foreach ($errors as $field => $raw) {
            $list = is_string($raw) ? [$raw] : (is_array($raw) ? array_filter($raw, 'is_scalar') : []);
            foreach ($list as $detail) {
                $details[] = $field === 'base' ? (string) $detail : $field . ': ' . $detail;
            }
        }

        return $details;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /** @return list<string> */
    public function getMessages(): array
    {
        return $this->messages;
    }

    /** @return array<string, mixed> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }
}
