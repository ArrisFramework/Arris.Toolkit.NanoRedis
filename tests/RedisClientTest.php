<?php

declare(strict_types=1);

// namespace Arris\Toolkit\RedisClient\Tests;

use Arris\Toolkit\RedisClient;
use Arris\Toolkit\RedisClientException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class TestSerializableValue
{
    public string $public = 'public';
    protected int $protected = 42;
    private array $private = ['a' => 1];
}

/**
 * Class RedisClient.
 */
class RedisClientTest extends TestCase
{
    /**
     * @var RedisClient
     */
    private $client;

    public function setUp(): void
    {
        if (
            !defined('REDIS_HOST') ||
            !defined('REDIS_PORT') ||
            !defined('REDIS_AUTH') ||
            !defined('REDIS_DATABASE')
        ) {
            echo 'Missing constants REDIS_HOST, REDIS_PORT, REDIS_DATABASE or REDIS_AUTH';
            exit();
        }
        $this->client = new RedisClient(REDIS_HOST, REDIS_PORT, REDIS_DATABASE, REDIS_AUTH);
    }

    public function tearDown(): void
    {
        $this->client->close();
    }

    public function testConnectionFail(): void
    {
        $this->expectException(RedisClientException::class);

        $this->client = new RedisClient('unknown');
        $this->client->set('no_server', 'test');
    }

    public function testDefaultSerializerIsJson(): void
    {
        self::assertSame(RedisClient::SERIALIZER_JSON, $this->client->getSerializer());
    }

    public function testGetSetSuccess(): void
    {
        $this->client->set('key', 'test');

        self::assertSame('"test"', $this->client->get('key', false));
        self::assertSame('test', $this->client->get('key', true));
    }

    public function testGetSetArray(): void
    {
        $this->client->set('key_array', ['test' => 'test']);

        self::assertSame('{"test":"test"}', $this->client->get('key_array', false));
        self::assertSame(['test' => 'test'], $this->client->get('key_array', true));
    }

    public function testGetSetJsonScalars(): void
    {
        $values = [
            'string' => 'test',
            'int' => 42,
            'float' => 1.5,
            'bool_true' => true,
            'bool_false' => false,
            'null' => null,
            'array' => ['a' => 1, 'b' => [2, 3]],
        ];

        foreach ($values as $name => $value) {
            $this->client->set('json_'.$name, $value);
            self::assertSame($value, $this->client->get('json_'.$name), $name);
        }
    }

    public function testGetSetArrayFail(): void
    {
        $this->client->getClient(true)->set('key_array_fail', 'test');

        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3000);

        $this->client->get('key_array_fail', true);
    }

    public function testJsonEncodeFail(): void
    {
        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3001);

        $this->client->set('key_json_fail', INF);
    }

    public function testSetJsonEncodeFlags(): void
    {
        $this->client->setJSONEncodeFlags(JSON_PRETTY_PRINT);
        $this->client->set('key_flags', ['a' => 1]);

        self::assertStringContainsString("\n", $this->client->get('key_flags', false));
        self::assertSame(['a' => 1], $this->client->get('key_flags', true));

        $this->client->setJSONEncodeFlags();
        $this->client->set('key_flags', ['a' => 1]);
        self::assertSame('{"a":1}', $this->client->get('key_flags', false));
    }

    public function testNativeSerializerRoundtrip(): void
    {
        $this->client->setSerializer(RedisClient::SERIALIZER_NATIVE);
        self::assertSame(RedisClient::SERIALIZER_NATIVE, $this->client->getSerializer());

        $object = new TestSerializableValue();

        $values = [
            'string' => 'test',
            'int' => 42,
            'float' => 1.234567890123456,
            'bool_true' => true,
            'bool_false' => false,
            'null' => null,
            'array' => ['a' => 1, 'b' => [2, 3]],
            'binary' => "\x00\x01\xff\xfe\x7f",
        ];

        foreach ($values as $name => $value) {
            $this->client->set('native_'.$name, $value);
            self::assertSame($value, $this->client->get('native_'.$name), $name);
        }

        $this->client->set('native_object', $object);
        $restored = $this->client->get('native_object');
        self::assertInstanceOf(TestSerializableValue::class, $restored);
        self::assertEquals($object, $restored);
    }

    public function testNativeRawValue(): void
    {
        $this->client->setSerializer(RedisClient::SERIALIZER_NATIVE);
        $value = ['a' => 1];

        $this->client->set('native_raw', $value);

        self::assertSame(serialize($value), $this->client->get('native_raw', false));
    }

    public function testNativeAllowedClasses(): void
    {
        $this->client->setSerializer(RedisClient::SERIALIZER_NATIVE);
        $this->client->set('native_allowed', new TestSerializableValue());

        $this->client->setNativeAllowedClasses([TestSerializableValue::class]);
        self::assertInstanceOf(TestSerializableValue::class, $this->client->get('native_allowed'));

        $this->client->setNativeAllowedClasses(false);
        self::assertInstanceOf('__PHP_Incomplete_Class', $this->client->get('native_allowed'));
    }

    public function testNativeDecodeFail(): void
    {
        $this->client->getClient(true)->set('native_broken', 'not a serialized value');
        $this->client->setSerializer(RedisClient::SERIALIZER_NATIVE);

        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3000);

        $this->client->get('native_broken');
    }

    public function testNativeEncodeFail(): void
    {
        $this->client->setSerializer(RedisClient::SERIALIZER_NATIVE);

        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3001);

        $this->client->set('native_closure', static function (): void {
        });
    }

    public function testNativeSerializerInConstructor(): void
    {
        $client = new RedisClient(
            REDIS_HOST,
            REDIS_PORT,
            REDIS_DATABASE,
            REDIS_AUTH,
            true,
            RedisClient::SERIALIZER_NATIVE
        );

        try {
            $client->set('native_ctor', ['x' => 1]);
            self::assertSame(['x' => 1], $client->get('native_ctor'));
        } finally {
            $client->close();
        }
    }

    public function testCustomSerializerCallables(): void
    {
        $this->client->setSerializer(
            static fn(mixed $value): string => base64_encode(serialize($value)),
            static fn(string $raw): mixed => unserialize(base64_decode($raw))
        );

        self::assertSame(RedisClient::SERIALIZER_CUSTOM, $this->client->getSerializer());

        $value = ['a' => new TestSerializableValue()];
        $this->client->set('custom_closure', $value);

        self::assertSame(base64_encode(serialize($value)), $this->client->get('custom_closure', false));
        self::assertEquals($value, $this->client->get('custom_closure'));
    }

    public function testCustomSerializerFunctionNames(): void
    {
        $this->client->setSerializer('strrev', 'strrev');

        $this->client->set('custom_functions', 'hello');

        self::assertSame('olleh', $this->client->get('custom_functions', false));
        self::assertSame('hello', $this->client->get('custom_functions'));
    }

    public function testCustomSerializerWithModeName(): void
    {
        $this->client->setSerializer(
            'my_mode',
            static fn(mixed $value): string => 'prefix:'.$value,
            static fn(string $raw): mixed => substr($raw, strlen('prefix:'))
        );

        self::assertSame('my_mode', $this->client->getSerializer());

        $this->client->set('custom_mode', 'value');
        self::assertSame('prefix:value', $this->client->get('custom_mode', false));
        self::assertSame('value', $this->client->get('custom_mode'));
    }

    public function testCustomSerializerReturnTypeFail(): void
    {
        $this->client->setSerializer(
            static fn(mixed $value): int => 123,
            static fn(string $raw): mixed => $raw
        );

        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3001);

        $this->client->set('custom_bad_return', 'value');
    }

    public function testCustomSerializerEncodeFail(): void
    {
        $this->client->setSerializer(
            static function (mixed $value): string {
                throw new RuntimeException('encode boom');
            },
            static fn(string $raw): mixed => $raw
        );

        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3001);

        $this->client->set('custom_encode_fail', 'value');
    }

    public function testCustomSerializerDecodeFail(): void
    {
        $this->client->setSerializer(
            static fn(mixed $value): string => (string)$value,
            static function (string $raw): mixed {
                throw new RuntimeException('decode boom');
            }
        );

        $this->client->set('custom_decode_fail', 'value');

        $this->expectException(RedisClientException::class);
        $this->expectExceptionCode(3000);

        $this->client->get('custom_decode_fail');
    }

    #[DataProvider('invalidSerializerConfigProvider')]
    public function testSetSerializerInvalidConfiguration(array $args): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->client->setSerializer(...$args);
    }

    public static function invalidSerializerConfigProvider(): array
    {
        return [
            'unknown name' => [['unknown_serializer']],
            'single closure' => [[static fn(mixed $v): string => (string)$v]],
            'encoder not callable' => [['not_a_function_xyz', 'strrev']],
            'decoder not callable' => [['strrev', 'not_a_function_xyz']],
            'empty mode' => [['', 'strrev', 'strrev']],
            'too many arguments' => [['json', 'strrev', 'strrev', 'extra']],
        ];
    }

    public function testSymfonySerializerAdapter(): void
    {
        $fake = new class {
            public array $calls = [];

            public function serialize(mixed $value, string $format, array $context = []): string
            {
                $this->calls[] = ['serialize', $format, $context];
                return json_encode($value, JSON_THROW_ON_ERROR);
            }

            public function deserialize(string $data, string $type, string $format, array $context = []): mixed
            {
                $this->calls[] = ['deserialize', $type, $format, $context];
                return json_decode($data, true, 512, JSON_THROW_ON_ERROR);
            }
        };

        $this->client->setSymfonySerializer($fake, 'array', ['groups' => ['test']]);
        self::assertSame(RedisClient::SERIALIZER_SYMFONY, $this->client->getSerializer());

        $this->client->set('symfony_key', ['a' => 1]);

        self::assertSame('{"a":1}', $this->client->get('symfony_key', false));
        self::assertSame(['a' => 1], $this->client->get('symfony_key'));
        self::assertSame(['serialize', 'json', ['groups' => ['test']]], $fake->calls[0]);
        self::assertSame(['deserialize', 'array', 'json', ['groups' => ['test']]], $fake->calls[1]);
    }

    public function testGetManyDefaultJson(): void
    {
        $this->client->set('many_json_1', ['a' => 1]);
        $this->client->set('many_json_2', ['b' => 2]);

        self::assertSame(
            ['many_json_1' => ['a' => 1], 'many_json_2' => ['b' => 2]],
            $this->client->getMany('many_json_*', true, true)
        );
    }

    public function testGetManyWithNativeSerializer(): void
    {
        $this->client->setSerializer(RedisClient::SERIALIZER_NATIVE);
        $value = new TestSerializableValue();

        $this->client->set('many_native_1', $value);
        $this->client->set('many_native_2', ['b' => 2]);

        $result = $this->client->getMany('many_native_*', true, true);
        self::assertEquals($value, $result['many_native_1']);
        self::assertSame(['b' => 2], $result['many_native_2']);

        $raw = $this->client->getMany('many_native_2', false);
        self::assertSame(serialize(['b' => 2]), $raw);
    }

    public function testGetManyQuestionMask(): void
    {
        $this->client->set('qmask_1', 'one');
        $this->client->set('qmask_2', 'two');
        $this->client->set('qmask_10', 'ten');

        $result = $this->client->getMany('qmask_?', true, true);
        self::assertSame(['qmask_1' => 'one', 'qmask_2' => 'two'], $result);
    }

    public function testDelete(): void
    {
        $this->client->set('key_delete', 'test');
        $this->client->delete('key_delete');

        self::assertFalse($this->client->get('key_delete', false));
    }

    public function testDeletePattern(): void
    {
        $this->client->set('key_delete', 'test');
        $this->client->set('key_delete2', 'test');
        $this->client->set('key_delete3', 'test');
        $this->client->delete('key_del*');

        self::assertFalse($this->client->get('key_delete', false));
        self::assertEquals(0, count($this->client->keys("key_de*")));
    }

    public function testDeletePatternCount(): void
    {
        $this->client->set('key_delete', 'test');
        $this->client->set('key_delete2', 'test');
        $this->client->set('key_delete3', 'test');

        self::assertCount(3, $this->client->delete('key_del*'));

        $this->client->delete('key_del*');
    }

    #[TestDox('Keys count test')]
    public function testKeysCount():void
    {
        $this->client->set('key_delete', 'test');
        $this->client->set('key_delete2', 'test');
        $this->client->set('key_delete3', 'test');

        self::assertCount(3, $this->client->keys("key_de*"));
    }

    public function testGetLastError(): void
    {
        self::assertNull($this->client->getLastError());
    }

    public function testKeys():void
    {
        $this->client->flushDatabase();
        $this->client->set('key_1', 1);
        $this->client->set('key_2', 1);
        $this->client->set('key_3', 1);

        $keys = $this->client->keys('key*');
        sort($keys);

        self::assertEquals(['key_1', 'key_2', 'key_3'], $keys);
    }

    public function testExists():void
    {
        $this->client->flushDatabase();
        $this->client->set('key_1', 1);

        self::assertTrue($this->client->exists('key_1'));
        self::assertFalse($this->client->exists('key_2'));
    }

    public function testIncrBy(): void
    {
        $this->client->flushDatabase();
        $this->client->set('key_42', 1000);

        $this->client->incrBy('key_42', 42);

        self::assertEquals(1042, $this->client->get('key_42'));
    }

    public function testDecrBy(): void
    {
        $this->client->flushDatabase();
        $this->client->set('key_42', 1042);

        $this->client->decrBy('key_42', 42);

        self::assertEquals(1000, $this->client->get('key_42'));
    }

    public function testGetSetTimeout(): void
    {
        $this->client->set('key_timeout', 'test', 2);

        self::assertSame('test', $this->client->get('key_timeout', true));
        self::assertSame('"test"', $this->client->get('key_timeout', false));

        sleep(3);
        self::assertFalse($this->client->get('key_timeout', false));
    }
}
