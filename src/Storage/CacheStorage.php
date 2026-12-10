<?php

declare(strict_types=1);

namespace Sponsorkit\Laravel\Storage;

use Illuminate\Contracts\Cache\Repository;
use Sponsorkit\Storage\Storage;

/** Keeps the client's state (token, cached result, nag counters) in a Laravel cache store. */
final class CacheStorage implements Storage
{
    public function __construct(
        private readonly Repository $cache,
        private readonly string $prefix = 'sponsorkit:state:',
    ) {
    }

    public function read(string $key): ?string
    {
        $value = $this->cache->get($this->prefix . $key);
        return is_string($value) ? $value : null;
    }

    public function write(string $key, string $data): void
    {
        if (!$this->cache->forever($this->prefix . $key, $data)) {
            throw new \RuntimeException('Could not write Sponsorkit state to the cache');
        }
    }

    public function delete(string $key): void
    {
        $this->cache->forget($this->prefix . $key);
    }
}
