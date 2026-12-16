<?php

declare(strict_types=1);

namespace Arris\Toolkit;

use Arris\Toolkit\Serializer\CallbackSerializer;
use Arris\Toolkit\Serializer\JsonSerializer;
use Arris\Toolkit\Serializer\NativeSerializer;
use Arris\Toolkit\Serializer\SerializerInterface;
use Arris\Toolkit\Serializer\SymfonySerializer;
use Redis;
use RedisException;

/**
 * RedisClient tiny wrapper
 *
 * НЕ поддерживает мультирежим.
 */
class RedisClient implements RedisClientInterface
{
    /**
     * @var Redis
     */
    public Redis $client;

    /**
     * @var string
     */
    private string $host;

    /**
     * @var int
     */
    private int $port;

    /**
     * @var string|null
     */
    private ?string $auth;

    /**
     * @var int|null
     */
    private ?int $database;

    /**
     * @var bool
     */
    private bool $enabled = true;

    /**
     * @var bool
     */
    public bool $is_connected = false;

    /**
     * @var int
     */
    private int $jsonFlags = JsonSerializer::DEFAULT_FLAGS;

    /**
     * @var SerializerInterface
     */
    private SerializerInterface $serializer;

    /**
     * @var string
     */
    private string $serializerMode = self::SERIALIZER_JSON;

    /**
     * @var array<class-string>|bool
     */
    private array|bool $nativeAllowedClasses = true;

    /**
     * @var SymfonySerializer|null
     */
    private ?SymfonySerializer $symfonySerializer = null;

    /**
     * Конструктор. Задает параметры.
     *
     * @throws RedisClientException
     */
    public function __construct(
        string $host = 'localhost',
        int $port = 6379,
        ?int $database = 0,
        ?string $auth = null,
        bool $enabled = true,
        string $serializer = self::SERIALIZER_JSON
    ) {
        // test extension
        // @codeCoverageIgnoreStart
        if (!extension_loaded('redis')) {
            throw new RedisClientException('Redis extension missing', 1000);
        }
        // @codeCoverageIgnoreEnd

        $this->host = $host;
        $this->port = $port;
        $this->auth = $auth;
        $this->database = $database;
        $this->enabled = $enabled;

        $this->client = new Redis();
        $this->serializer = new JsonSerializer($this->jsonFlags);
        $this->setSerializer($serializer);
    }

    /**
     * Хелпер, устанавливает хост
     *
     * @param $host
     * @return $this
     */
    public function setHost($host = null):RedisClient
    {
        $this->host = $host !== null ? $host : $this->host;
        return $this;
    }

    /**
     * Хелпер, устанавливает порт
     *
     * @param $port
     * @return $this
     */
    public function setPort($port = null):RedisClient
    {
        $this->port = $port !== null ? $port : $this->port;
        return $this;
    }

    /**
     * Хелпер, устанавливает БД
     *
     * @param $database
     * @return $this
     */
    public function setDatabase($database = null):RedisClient
    {
        $this->database = $database !== null ? $database : $this->database;
        return $this;
    }

    /**
     * Хелпер, устанавливает флаг "enabled"
     *
     * @param $enabled
     * @return $this
     */
    public function enable($enabled = null):RedisClient
    {
        $this->enabled = $enabled !== null ? $enabled : $this->enabled;
        return $this;
    }

    /**
     * Устанавливает соединение с Redis
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    public function connect($host = null, $port = null, $database = null, $enabled = null): bool
    {
        $this->host = $host !== null ? $host : $this->host;
        $this->port = $port !== null ? $port : $this->port;
        $this->database = $database !== null ? $database : $this->database;
        $this->enabled = $enabled !== null ? $enabled : $this->enabled;

        return $this->tryConnect();
    }

    /**
     * Пытается установить соединение с REDIS
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    private function tryConnect(): bool
    {
        if (!$this->enabled) {
            return false;
        }

        if (!$this->client->isConnected()) {
            try {
                @$this->client->connect($this->host, $this->port);

                // AUTH строго до SELECT: при requirepass любой SELECT (даже 0)
                // вернёт NOAUTH, если пароль ещё не предъявлен.
                if (null !== $this->auth && !$this->client->auth($this->auth)) {
                    throw new RedisClientException('Connection auth failed', 2002);
                }

                $this->client->select($this->database);
                $this->is_connected = true;
            } catch (RedisException $e) {
                throw new RedisClientException($e->getMessage(), 2001);
            }
        }

        return true;
    }

    /**
     * Устанавливает базу данных
     *
     * @throws RedisException|RedisClientException
     */
    public function useDatabase(int $database):bool
    {
        if (!$this->enabled) {
            return false;
        }

        $this->tryConnect();

        return $this->client->select($database);
    }

    /**
     * @throws RedisClientException
     * @throws RedisException
     */
    public function getDatabase():int
    {
        if (!$this->enabled) {
            return -1;
        }

        $this->tryConnect();

        return $this->client->getDbNum();
    }

    /**
     * Очищает базу полностью
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    public function flushDatabase($async = null): bool
    {
        if (!$this->enabled) {
            return false;
        }
        $this->tryConnect();

        return $this->client->flushDB($async);
    }

    /**
     * set value to Redis.
     * optional $timeout in seconds.
     *
     * @param string $key
     * @param mixed $value
     * @param int|null $timeout
     *
     * @return bool
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    public function set(string $key, mixed $value, ?int $timeout = null): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $this->tryConnect();

        $encoded = $this->serializer->encode($value);

        return  null === $timeout
            ? $this->client->set($key, $encoded)
            : $this->client->setex($key, $timeout, $encoded);
    }

    /**
     * Устанавливает таймаут ключа
     *
     * @throws RedisException
     * @throws RedisClientException
     */
    public function expire(string $key, int $ttl = 0):bool
    {
        if (!$this->enabled) {
            return false;
        }
        $this->tryConnect();

        return $this->client->expire($key, $ttl);
    }

    /**
     * Проверяет существование ключа
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    public function exists(string $key):bool
    {
        if (!$this->enabled) {
            return false;
        }
        $this->tryConnect();

        return (bool)$this->client->exists($key);
    }

    /**
     * get value from Redis
     * if $isJson=true, try to convert retrieved data to json.
     *
     * @return mixed|bool|string
     *
     * @throws RedisClientException|RedisException
     */
    public function get(string $key, bool $decodeJSON = true): mixed
    {
        if (!$this->enabled) {
            return false;
        }

        $this->tryConnect();

        $r = $this->client->get($key);

        if (false !== $r && $decodeJSON) {
            $r = $this->serializer->decode($r);
        }

        return $r;
    }

    /**
     * @param string $key
     * @param bool $decodeJSON
     * @param bool $sortKeys
     * @return mixed (array of mixed|mixed)
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    public function getMany(string $key, bool $decodeJSON = true, bool $sortKeys = false): mixed
    {
        if (!$this->enabled) {
            return false;
        }

        $this->tryConnect();

        // Если ключ содержит символы маскировки (например, *, ?, [...])
        if (strpbrk($key, '*?[') !== false) {
            $result = [];
            $iterator = null;

            do {
                // SCAN возвращает массив ключей и новый курсор
                $keys = $this->client->scan($iterator, $key, 100); // 100 - количество элементов за итерацию

                if (!empty($keys)) {
                    $values = $this->client->mget($keys);

                    foreach ($keys as $i => $k) {
                        if (false !== $values[$i]) {
                            $value = $decodeJSON ? $this->serializer->decode($values[$i]) : $values[$i];
                            $result[$k] = $value;
                        }
                    }
                }
            } while ($iterator !== 0); // Курсор 0 означает завершение итерации

            if ($sortKeys) {
                ksort($result);
            }

            return $result;
        }

        // Обычный запрос одного ключа
        $r = $this->client->get($key);

        if (false !== $r && $decodeJSON) {
            $r = $this->serializer->decode($r);
        }

        return $r;
    }



    /**
     * Delete redis key(s) by mask.
     * Удаляет ключи по маске.
     *
     * @param string $key
     * @return array - список удаленных ключей
     * @throws RedisClientException
     * @throws RedisException
     */
    public function delete(string $key): array
    {
        if (!$this->enabled) {
            return [];
        }
        $deletedKeys = [];

        $this->tryConnect();

        $iterator = null;
        do {
            // SCAN возвращает часть ключей и новый курсор
            $keys = $this->client->scan($iterator, $key, 100);

            if (!empty($keys)) {
                $deleted = $this->client->del($keys);

                if (is_int($deleted)) {
                    if ($deleted > 0) {
                        $deletedKeys = array_merge($deletedKeys, $keys);
                    }
                }
            }

        } while ($iterator !== 0);

        return $deletedKeys;
    }

    /**
     * Return redis key(s) by mask.
     * Возвращает ключи по маске.
     *
     * @throws RedisClientException
     * @throws RedisException
     */
    public function keys(string $key, $sort_keys = true):array
    {
        if (!$this->enabled) {
            return [];
        }

        $this->tryConnect();
        $found_keys = [];

        $iterator = null;
        do {
            $keys = $this->client->scan($iterator, $key, 100);
            if (!empty($keys) && is_array($keys)) {
                $found_keys = array_merge($found_keys, $keys);
            }
        } while ($iterator !== 0);

        if ($sort_keys) {
            ksort($found_keys);
        }

        return $found_keys;
    }

    /**
     * Увеличивает ключ на N
     *
     * @throws RedisException
     * @throws RedisClientException
     */
    public function incrBy($key, $value = 1): bool|int
    {
        if (!$this->enabled) {
            return false;
        }
        $this->tryConnect();

        return $this->client->incrBy($key, $value);
    }

    /**
     * Уменьшает ключ на N
     *
     * @throws RedisException
     * @throws RedisClientException
     */
    public function decrBy($key, $value = 1): bool|int
    {
        if (!$this->enabled) {
            return false;
        }
        $this->tryConnect();

        return $this->client->decrBy($key, $value);
    }

    /**
     * return Redis client instance
     *
     * @param bool $try_connect
     * @return Redis
     * @throws RedisClientException
     * @throws RedisException
     */
    public function getClient(bool $try_connect = false): Redis
    {
        if (!$this->enabled) {
            return $this->client;
        }

        if ($try_connect) {
            $this->tryConnect();
        }

        return $this->client;
    }

    /**
     * get last Redis error msg.
     *
     * @throws RedisException|RedisClientException
     */
    public function getLastError(): ?string
    {
        if (!$this->enabled) {
            return 'Not connected';
        }

        $this->tryConnect();

        return $this->client->getLastError();
    }

    /**
     * close Redis connection.
     * @throws RedisException
     */
    public function close(): void
    {
        if ($this->client->isConnected()) {
            $this->client->close();
        }
        $this->is_connected = false;
    }

    /**
     * Устанавливает сериализатор значений.
     *
     * Формы вызова:
     *  - setSerializer('json'|'native'|'symfony')
     *  - setSerializer(callable $encoder, callable $decoder)
     *  - setSerializer(string $mode, callable $encoder, callable $decoder)
     *
     * @throws \InvalidArgumentException
     */
    public function setSerializer(
        string|callable $arg1,
        string|callable|null $arg2 = null,
        string|callable|null $arg3 = null
    ): RedisClient {
        $argc = func_num_args();

        if ($argc < 1 || $argc > 3) {
            throw new \InvalidArgumentException('setSerializer() expects 1, 2 or 3 arguments');
        }

        if ($argc === 1) {
            if (!is_string($arg1)) {
                throw new \InvalidArgumentException('Single-argument setSerializer() expects a serializer name');
            }

            switch ($arg1) {
                case self::SERIALIZER_JSON:
                    $this->serializer = new JsonSerializer($this->jsonFlags);
                    $this->serializerMode = self::SERIALIZER_JSON;
                    return $this;

                case self::SERIALIZER_NATIVE:
                    $this->serializer = new NativeSerializer($this->nativeAllowedClasses);
                    $this->serializerMode = self::SERIALIZER_NATIVE;
                    return $this;

                case self::SERIALIZER_SYMFONY:
                    if ($this->symfonySerializer === null) {
                        if (!class_exists(\Symfony\Component\Serializer\Serializer::class)
                            && !interface_exists(\Symfony\Component\Serializer\SerializerInterface::class)
                        ) {
                            throw new \InvalidArgumentException('symfony/serializer is not installed');
                        }
                        throw new \InvalidArgumentException(
                            'SERIALIZER_SYMFONY must be configured via setSymfonySerializer()'
                        );
                    }
                    $this->serializer = $this->symfonySerializer;
                    $this->serializerMode = self::SERIALIZER_SYMFONY;
                    return $this;

                default:
                    throw new \InvalidArgumentException('Unknown serializer: '.$arg1);
            }
        }

        if ($argc === 2) {
            $this->setSerializerPair(self::SERIALIZER_CUSTOM, $arg1, $arg2);
            return $this;
        }

        if (!is_string($arg1) || $arg1 === '') {
            throw new \InvalidArgumentException('Three-argument setSerializer() expects a non-empty mode name');
        }

        $this->setSerializerPair($arg1, $arg2, $arg3);
        return $this;
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function setSerializerPair(string $mode, mixed $encoder, mixed $decoder): void
    {
        if (!is_callable($encoder)) {
            throw new \InvalidArgumentException('Serializer encoder must be callable');
        }
        if (!is_callable($decoder)) {
            throw new \InvalidArgumentException('Serializer decoder must be callable');
        }

        $this->serializer = new CallbackSerializer($encoder, $decoder);
        $this->serializerMode = $mode;
    }

    public function getSerializer(): string
    {
        return $this->serializerMode;
    }

    /**
     * @param array<class-string>|bool $allowedClasses
     */
    public function setNativeAllowedClasses(array|bool $allowedClasses): RedisClient
    {
        $this->nativeAllowedClasses = $allowedClasses;

        if ($this->serializer instanceof NativeSerializer) {
            $this->serializer->setAllowedClasses($allowedClasses);
        }

        return $this;
    }

    public function setSymfonySerializer(object $serializer, string $type, array $context = []): RedisClient
    {
        $this->symfonySerializer = new SymfonySerializer($serializer, $type, $context);
        $this->serializer = $this->symfonySerializer;
        $this->serializerMode = self::SERIALIZER_SYMFONY;

        return $this;
    }

    /**
     * Устанавливает флаги JSON-кодирования по-умолчанию
     *
     * @param int $flags
     * @return void
     */
    public function setJSONEncodeFlags(int $flags = JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES): void
    {
        $this->jsonFlags = $flags;

        if ($this->serializer instanceof JsonSerializer) {
            $this->serializer->setFlags($flags);
        }
    }

}
