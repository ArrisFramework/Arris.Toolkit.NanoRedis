<?php

declare(strict_types=1);

namespace Arris\Toolkit\Serializer;

use Arris\Toolkit\RedisClientException;
use JsonException;

class JsonSerializer implements SerializerInterface
{
    public const DEFAULT_FLAGS = JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES;

    private int $flags;

    public function __construct(int $flags = self::DEFAULT_FLAGS)
    {
        $this->flags = $flags;
    }

    public function setFlags(int $flags): void
    {
        $this->flags = $flags;
    }

    public function getFlags(): int
    {
        return $this->flags;
    }

    public function encode(mixed $value): string
    {
        try {
            return json_encode($value, $this->flags | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RedisClientException('JSON encode failed: '.$e->getMessage(), 3001, $e);
        }
    }

    public function decode(string $raw): mixed
    {
        try {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RedisClientException('JSON decode failed: '.$e->getMessage(), 3000, $e);
        }
    }
}
