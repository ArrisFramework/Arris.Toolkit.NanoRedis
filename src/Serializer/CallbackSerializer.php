<?php

declare(strict_types=1);

namespace Arris\Toolkit\Serializer;

use Arris\Toolkit\RedisClientException;

class CallbackSerializer implements SerializerInterface
{
    private \Closure $encoder;
    private \Closure $decoder;

    public function __construct(callable $encoder, callable $decoder)
    {
        $this->encoder = \Closure::fromCallable($encoder);
        $this->decoder = \Closure::fromCallable($decoder);
    }

    public function encode(mixed $value): string
    {
        try {
            $encoded = ($this->encoder)($value);
        } catch (\Throwable $e) {
            throw new RedisClientException('Serializer encode failed: '.$e->getMessage(), 3001, $e);
        }

        if (!is_string($encoded)) {
            throw new RedisClientException(
                'Serializer encode must return string, '.get_debug_type($encoded).' given',
                3001
            );
        }

        return $encoded;
    }

    public function decode(string $raw): mixed
    {
        try {
            return ($this->decoder)($raw);
        } catch (\Throwable $e) {
            throw new RedisClientException('Serializer decode failed: '.$e->getMessage(), 3000, $e);
        }
    }
}
