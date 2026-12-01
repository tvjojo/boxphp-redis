<?php
/**
 * BoxPHP Framework
 *
 * Copyright 2026 BoxPHP
 * By tvjojo, asterhuang, 黄波涛; 5viv.com
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *     http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

/**
 * RedisPool Redis 连接池
 */
namespace BoxPHP\Redis\Redis;

class RedisPool
{
    /** @var array<int, RedisInterface> */
    protected array $pool = [];

    /** @var RedisInterface[] */
    protected array $available = [];

    /** @var array<int, bool> */
    protected array $leased = [];
    protected int $maxSize;
    protected int $currentSize = 0;
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->maxSize = max(1, (int)($config['pool_max_size'] ?? 10));
    }

    public function get(): RedisInterface
    {
        while ($this->available !== []) {
            $conn = array_pop($this->available);
            $id = spl_object_id($conn);
            if ($conn->isConnected() && isset($this->pool[$id])) {
                $this->leased[$id] = true;
                $this->attachRelease($conn);
                return $conn;
            }
            $this->discard($conn);
        }

        if ($this->currentSize >= $this->maxSize) {
            throw new \RuntimeException('Redis pool exhausted');
        }

        $conn = $this->createConnection();
        $id = spl_object_id($conn);
        $this->pool[$id] = $conn;
        $this->currentSize++;
        $this->leased[$id] = true;
        $this->attachRelease($conn);
        return $conn;
    }

    public function put(RedisInterface $conn): void
    {
        $id = spl_object_id($conn);
        if (!isset($this->pool[$id], $this->leased[$id])) {
            return;
        }

        unset($this->leased[$id]);
        $conn->setReleaseCallback(null);

        if ($conn->isConnected()) {
            $this->available[] = $conn;
            return;
        }

        $this->discard($conn);
    }

    protected function createConnection(): RedisConnection
    {
        $conn = new RedisConnection($this->config);
        if (!$conn->connect(
            $this->config['host'] ?? '127.0.0.1',
            (int)($this->config['port'] ?? 6379),
            (float)($this->config['timeout'] ?? 2.0)
        )) {
            throw new \RuntimeException('Redis connection failed');
        }
        return $conn;
    }

    public function getStatus(): array
    {
        return [
            'max_size' => $this->maxSize,
            'current_size' => $this->currentSize,
            'available' => count($this->available),
            'in_use' => count($this->leased),
        ];
    }

    public function destroy(): void
    {
        foreach ($this->pool as $conn) {
            $conn->setReleaseCallback(null);
            $conn->disconnect();
        }
        $this->pool = [];
        $this->available = [];
        $this->leased = [];
        $this->currentSize = 0;
    }

    protected function attachRelease(RedisInterface $conn): void
    {
        $id = spl_object_id($conn);
        $pool = \WeakReference::create($this);
        $conn->setReleaseCallback(function (RedisInterface $released) use ($pool, $id): void {
            $owner = $pool->get();
            if ($owner !== null && spl_object_id($released) === $id) {
                $owner->put($released);
            }
        });
    }

    protected function discard(RedisInterface $conn): void
    {
        $id = spl_object_id($conn);
        if (!isset($this->pool[$id])) {
            return;
        }
        unset($this->leased[$id], $this->pool[$id]);
        $conn->setReleaseCallback(null);
        $conn->disconnect();
        $this->currentSize = max(0, $this->currentSize - 1);
    }
}
