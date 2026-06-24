<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Idempotency Header Name
    |--------------------------------------------------------------------------
    |
    | This value determines the name of the HTTP header that will be inspected
    | to identify an idempotency key. You may change this to match your needs.
    |
    */
    'header_name' => 'X-Idempotency-Key',

    /*
    |--------------------------------------------------------------------------
    | Default Cache Time To Live (TTL)
    |--------------------------------------------------------------------------
    |
    | The default time in seconds that idempotent responses should be cached.
    | By default, this is set to 86400 seconds (24 hours).
    |
    */
    'ttl' => 86400,

    /*
    |--------------------------------------------------------------------------
    | Cache Driver
    |--------------------------------------------------------------------------
    |
    | The cache driver used to store the idempotent responses and locks.
    | It is highly recommended to use a driver that supports atomic locks
    | like Redis or Memcached to prevent race conditions.
    |
    */
    'cache_driver' => env('IDEMPOTENCY_CACHE_DRIVER', 'redis'),

    /*
    |--------------------------------------------------------------------------
    | Ignored HTTP Methods
    |--------------------------------------------------------------------------
    |
    | Requests using these HTTP methods will bypass the idempotency check
    | entirely, as they are considered safe and idempotent by definition.
    |
    */
    'ignored_methods' => ['GET', 'HEAD', 'OPTIONS'],
];
