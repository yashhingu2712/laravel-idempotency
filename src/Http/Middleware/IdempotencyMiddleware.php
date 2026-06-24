<?php

declare(strict_types=1);

namespace Workflow\Idempotency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class IdempotencyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $ignoredMethods = config('idempotency.ignored_methods', ['GET', 'HEAD', 'OPTIONS']);
        
        if (in_array($request->method(), $ignoredMethods, true)) {
            return $next($request);
        }

        $headerName = config('idempotency.header_name', 'X-Idempotency-Key');
        $idempotencyKey = $request->header($headerName);

        if (! $idempotencyKey || ! is_string($idempotencyKey)) {
            return $next($request);
        }

        $cacheDriver = config('idempotency.cache_driver', 'redis');
        $ttl = (int) config('idempotency.ttl', 86400);
        $cachePrefix = 'idempotency:';

        $cacheStore = Cache::store($cacheDriver);
        
        // Generate a unique cache key based on the idempotency key and user/request context if needed.
        // Usually the key itself should be globally unique per client/action.
        $cacheKey = $cachePrefix . $idempotencyKey;
        $lockKey = $cachePrefix . 'lock:' . $idempotencyKey;

        // Check if response is already cached
        if ($cachedResponse = $cacheStore->get($cacheKey)) {
            return $this->unserializeResponse($cachedResponse)
                        ->header('X-Cache-Lookup', 'HIT - Idempotent');
        }

        // Acquire an atomic lock to prevent race conditions
        $lock = $cacheStore->lock($lockKey, 10);

        if (! $lock->get()) {
            // Lock could not be acquired (another request is processing this key concurrently)
            return new JsonResponse([
                'message' => 'Conflict: Another request with this idempotency key is currently being processed.'
            ], SymfonyResponse::HTTP_CONFLICT);
        }

        try {
            // Double-check cache in case it was written while waiting for the lock (though we don't block wait here)
            // As we used get() without block, if we get here, we are the only one processing.
            if ($cachedResponse = $cacheStore->get($cacheKey)) {
                return $this->unserializeResponse($cachedResponse)
                            ->header('X-Cache-Lookup', 'HIT - Idempotent');
            }

            /** @var \Symfony\Component\HttpFoundation\Response $response */
            $response = $next($request);

            if ($this->shouldCacheResponse($response)) {
                $cacheStore->put($cacheKey, $this->serializeResponse($response), $ttl);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * Determine if the response should be cached.
     */
    private function shouldCacheResponse(SymfonyResponse $response): bool
    {
        return $response->isSuccessful() || $response->isClientError();
    }

    /**
     * Serialize the response for caching.
     */
    private function serializeResponse(SymfonyResponse $response): string
    {
        $headers = $response->headers->all();
        $content = $response->getContent();
        $statusCode = $response->getStatusCode();

        return serialize([
            'headers' => $headers,
            'content' => $content,
            'status_code' => $statusCode,
        ]);
    }

    /**
     * Unserialize the cached response.
     */
    private function unserializeResponse(string $serializedResponse): SymfonyResponse
    {
        $data = unserialize($serializedResponse);

        $response = new Response($data['content'], $data['status_code']);
        foreach ($data['headers'] as $key => $values) {
            foreach ($values as $value) {
                $response->header($key, $value);
            }
        }

        return $response;
    }
}
