# RedisClient

Простой класс, обеспечивающий wrapper над Redis.

Based on https://github.com/mp3000mp/RedisClient

Installation
------------

```sh
composer require karelwintersky/arris.toolkit.nanoredis
```


Usage
-----

```php
define('REDIS_HOST', 'localhost');
define('REDIS_PORT', 6379);
define('REDIS_DATABASE', 0);
define('REDIS_AUTH', null);

$client = new RedisClient(host: REDIS_HOST, port: REDIS_PORT, enabled: true);

$client->connect(); // необязательно!

// simple get set system
$client->set('key', 'value');
$val = $client->get('key');

// this value will be converted into json text into redis
$client->set('key_array', ['test' => 'test']);
// сохраняет '{"test":"test"}'

$client->get('key_array');
// возвращает ['test' => 'test']
$client->get('key_array', true);

// this key will live 120 seconds
$client->set('key', 'test', 120); 
$client->delete('key');

// delete keys by pattern
$client->set('key_delete', 'test');
$client->set('key_delete2', 'test');
$client->set('key_delete3', 'test');
$client->delete('key_del*');

// смена БД
$client->setDatabase(1);
$client->set('key_1', 1);

$сlient->setDatabase(1);
var_dump( $client->getDatabase()); // 1

$сlient->flushDatabase(); // flush database 

// get Many

$сlient->set('key_1', 1);
$сlient->set('key_2', 2);
$сlient->set('key_3', 3);
$сlient->set('key_4', 4);

var_dump($сlient->getMany('*y_*', sortKeys: true));


// close connection
$client->close();

```

Serialization
-------------

Выбранный сериализатор применяется ко **всем** значениям без автоопределения формата:
`set()` всегда кодирует значение, `get()` / `getMany()` всегда декодируют его (кроме явного
запроса сырой строки `get($key, false)`).

По умолчанию используется `json`:

```php
$client = new RedisClient(host: REDIS_HOST, port: REDIS_PORT); // serializer: 'json'
```

### JSON

```php
$client->setSerializer(RedisClient::SERIALIZER_JSON); // можно не вызывать — режим по умолчанию
$client->set('user', ['id' => 1, 'name' => 'Alice']); // в Redis: {"id":1,"name":"Alice"}
$client->get('user'); // ['id' => 1, 'name' => 'Alice']
$client->setJSONEncodeFlags(JSON_PRETTY_PRINT);        // флаги json_encode
```

### Native (`serialize` / `unserialize`)

Подходит для объектов, бинарных строк и точных типов (float, bool, null):

```php
$client->setSerializer(RedisClient::SERIALIZER_NATIVE);

$client->set('entity', $dto);            // serialize($dto)
$client->get('entity');                  // объект DTO
$client->get('entity', false);           // сырая строка из Redis

// Ограничение классов при десериализации
$client->setNativeAllowedClasses([App\Dto::class]);
$client->setNativeAllowedClasses(false); // не разрешать объекты
```

Или через конструктор:

```php
$client = new RedisClient(
    host: REDIS_HOST,
    port: REDIS_PORT,
    database: REDIS_DATABASE,
    auth: REDIS_AUTH,
    enabled: true,
    serializer: RedisClient::SERIALIZER_NATIVE,
);
```

> **Безопасность:** `unserialize()` опасен для недоверенных данных. Если значение в Redis
> может быть изменено извне, ограничивайте классы через `setNativeAllowedClasses()` или
> отключите объекты (`false`). По умолчанию `allowed_classes` = `true`.

### Свои сериализаторы

Три формы вызова `setSerializer()`:

```php
// 1. Встроенный по имени
$client->setSerializer('json');
$client->setSerializer('native');

// 2. Пара функций / замыканий: encoder, decoder
$client->setSerializer('base64_encode', 'base64_decode');

$client->setSerializer(
    fn(mixed $value): string => msgpack_pack($value),
    fn(string $raw): mixed => msgpack_unpack($raw)
);

// 3. Имя режима + пара encoder/decoder
$client->setSerializer('msgpack', 'msgpack_pack', 'msgpack_unpack');

$client->getSerializer(); // 'msgpack'
```

Encoder обязан вернуть `string`. Ошибки кодирования бросаются как
`RedisClientException` с кодом `3001`, декодирования — с кодом `3000`; ошибки
конфигурации `setSerializer()` — `InvalidArgumentException`.

### Symfony Serializer (опционально)

Требует установленный `symfony/serializer` (указан в `suggest`):

```php
$client->setSymfonySerializer($serializer, MyDto::class, ['groups' => ['api']]);
// или: $client->setSerializer(RedisClient::SERIALIZER_SYMFONY) после настройки
$client->set('dto', $dto);  // $serializer->serialize($dto, 'json', $context)
$client->get('dto');        // $serializer->deserialize($raw, MyDto::class, 'json', $context)
```

### Ограничения форматов

- `json`: не сохраняет бинарные строки (невалидный UTF-8 заменяется/ломается), не различает
  объекты и ассоциативные массивы, теряет часть точности float; `JSON_NUMERIC_CHECK` в
  стандартных флагах превращает строки `"123"` в числа.
- `native`: сохраняет типы и бинарь, но данные не читаются из других языков, а `unserialize`
  требует доверенного источника (см. предупреждение выше); замыкания и ресурсы не
  сериализуются.
- Отсутствующий ключ, как и раньше, возвращает `false` — это неотличимо от сохранённого
  значения `false`; для проверки наличия используйте `exists()`.
- При смене сериализатора старые ключи больше не читаются новым декодером — формат один на
  весь клиент.
