<?php

declare(strict_types=1);

namespace Arris\Toolkit\Serializer;

use Arris\Toolkit\RedisClientException;

class SymfonySerializer implements SerializerInterface
{
    private object $serializer;
    private string $type;
    private array $context;

    public function __construct(object $serializer, string $type, array $context = [])
    {
        if (!method_exists($serializer, 'serialize') || !method_exists($serializer, 'deserialize')) {
            throw new \InvalidArgumentException('Symfony serializer must provide serialize() and deserialize() methods');
        }

        $this->serializer = $serializer;
        $this->type = $type;
        $this->context = $context;
    }

    public function encode(mixed $value): string
    {
        try {
            $encoded = $this->serializer->serialize($value, 'json', $this->context);
        } catch (\Throwable $e) {
            throw new RedisClientException('Symfony encode failed: '.$e->getMessage(), 3001, $e);
        }

        if (!is_string($encoded)) {
            throw new RedisClientException(
                'Symfony encode must return string, '.get_debug_type($encoded).' given',
                3001
            );
        }

        return $encoded;
    }

    public function decode(string $raw): mixed
    {
        try {
            return $this->serializer->deserialize($raw, $this->type, 'json', $this->context);
        } catch (\Throwable $e) {
            throw new RedisClientException('Symfony decode failed: '.$e->getMessage(), 3000, $e);
        }
    }
}
