<?php

declare(strict_types=1);

namespace Arris\Toolkit\Serializer;

interface SerializerInterface
{
    /**
     * @throws \Arris\Toolkit\RedisClientException
     */
    public function encode(mixed $value): string;

    /**
     * @throws \Arris\Toolkit\RedisClientException
     */
    public function decode(string $raw): mixed;
}
