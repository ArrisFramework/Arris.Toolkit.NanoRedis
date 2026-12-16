<?php

declare(strict_types=1);

namespace Arris\Toolkit\Serializer;

use Arris\Toolkit\RedisClientException;

class NativeSerializer implements SerializerInterface
{
    /**
     * @var array<class-string>|bool
     */
    private array|bool $allowedClasses;

    /**
     * @param array<class-string>|bool $allowedClasses
     */
    public function __construct(array|bool $allowedClasses = true)
    {
        $this->allowedClasses = $allowedClasses;
    }

    /**
     * @param array<class-string>|bool $allowedClasses
     */
    public function setAllowedClasses(array|bool $allowedClasses): void
    {
        $this->allowedClasses = $allowedClasses;
    }

    /**
     * @return array<class-string>|bool
     */
    public function getAllowedClasses(): array|bool
    {
        return $this->allowedClasses;
    }

    public function encode(mixed $value): string
    {
        try {
            return serialize($value);
        } catch (\Throwable $e) {
            throw new RedisClientException('Native encode failed: '.$e->getMessage(), 3001, $e);
        }
    }

    public function decode(string $raw): mixed
    {
        $error = null;

        set_error_handler(static function (int $severity, string $message) use (&$error): bool {
            $error = $message;
            return true;
        });

        try {
            $value = unserialize($raw, ['allowed_classes' => $this->allowedClasses]);
        } catch (\Throwable $e) {
            throw new RedisClientException('Native decode failed: '.$e->getMessage(), 3000, $e);
        } finally {
            restore_error_handler();
        }

        if ($error !== null || (false === $value && $raw !== 'b:0;')) {
            throw new RedisClientException(
                'Native decode failed'.($error !== null ? ': '.$error : ''),
                3000
            );
        }

        return $value;
    }
}
