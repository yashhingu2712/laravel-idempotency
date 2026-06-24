<?php

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Workflow\Idempotency\Http\Middleware\IdempotencyMiddleware;

it('skips idempotency check for ignored methods', function () {
    $request = Request::create('/api/test', 'GET');
    $middleware = new IdempotencyMiddleware();

    $response = $middleware->handle($request, function ($req) {
        return new Response('Success', 200);
    });

    expect($response->getStatusCode())->toBe(200);
    expect($response->headers->has('X-Cache-Lookup'))->toBeFalse();
});

it('skips idempotency check if header is missing', function () {
    $request = Request::create('/api/test', 'POST');
    $middleware = new IdempotencyMiddleware();

    $response = $middleware->handle($request, function ($req) {
        return new Response('Success', 200);
    });

    expect($response->getStatusCode())->toBe(200);
    expect($response->headers->has('X-Cache-Lookup'))->toBeFalse();
});

it('caches response on first idempotent request', function () {
    $request = Request::create('/api/test', 'POST');
    $request->headers->set('X-Idempotency-Key', 'test-key-123');
    $middleware = new IdempotencyMiddleware();

    $response = $middleware->handle($request, function ($req) {
        return new Response('Created', 201);
    });

    expect($response->getStatusCode())->toBe(201);
    expect($response->headers->has('X-Cache-Lookup'))->toBeFalse();

    // Verify cache has it
    $cacheKey = 'idempotency:test-key-123';
    expect(Cache::store('array')->has($cacheKey))->toBeTrue();
});

it('returns exactly the same cached response on subsequent requests', function () {
    $request1 = Request::create('/api/test', 'POST');
    $request1->headers->set('X-Idempotency-Key', 'test-key-456');
    $middleware = new IdempotencyMiddleware();

    // First request
    $response1 = $middleware->handle($request1, function ($req) {
        return new Response('Created Process', 201);
    });

    expect($response1->getStatusCode())->toBe(201);
    expect($response1->headers->has('X-Cache-Lookup'))->toBeFalse();

    // Second request with same key
    $request2 = Request::create('/api/test', 'POST');
    $request2->headers->set('X-Idempotency-Key', 'test-key-456');
    
    $response2 = $middleware->handle($request2, function ($req) {
        return new Response('Should not be executed', 500);
    });

    expect($response2->getStatusCode())->toBe(201);
    expect($response2->getContent())->toBe('Created Process');
    expect($response2->headers->get('X-Cache-Lookup'))->toBe('HIT - Idempotent');
});

it('returns conflict if lock cannot be acquired during concurrent requests', function () {
    // We can simulate lock failure by creating a mock for the cache store
    $cacheStore = Mockery::mock(ArrayStore::class)->makePartial();
    $cacheStore->shouldReceive('lock')->once()->andReturn(
        Mockery::mock('Illuminate\Contracts\Cache\Lock')->shouldReceive('get')->once()->andReturn(false)->getMock()
    );
    $cacheStore->shouldReceive('get')->andReturn(null);

    Cache::shouldReceive('store')->with('array')->andReturn(new Repository($cacheStore));

    $request = Request::create('/api/test', 'POST');
    $request->headers->set('X-Idempotency-Key', 'test-key-concurrent');
    $middleware = new IdempotencyMiddleware();

    $response = $middleware->handle($request, function ($req) {
        return new Response('Created', 201);
    });

    expect($response->getStatusCode())->toBe(409);
    $content = json_decode($response->getContent(), true);
    expect($content['message'])->toContain('Conflict: Another request');
});
