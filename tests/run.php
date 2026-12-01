<?php
/**
 * Redis 包测试 - 修正版
 */
require_once __DIR__ . '/../vendor/autoload.php';

use BoxPHP\Redis\Redis\RedisInterface;

echo "=== BoxPHP Redis Package Tests ===\n\n";
$passed = 0;
$failed = 0;

// Test 1: RedisInterface
echo "1. RedisInterface Mock\n";
try {
    // 使用匿名类模拟 Redis
    $redis = new class implements RedisInterface {
        private array $data = [];
        private array $zsets = [];
        private bool $connected = false;
        private ?\Closure $releaseCallback = null;
        
        public function connect(string $host, int $port, float $timeout = 0): bool {
            $this->connected = true;
            return true;
        }
        public function disconnect(): void { $this->connected = false; }
        public function isConnected(): bool { return $this->connected; }
        public function setReleaseCallback(?\Closure $callback): void { $this->releaseCallback = $callback; }
        public function release(): void {
            $callback = $this->releaseCallback;
            $this->releaseCallback = null;
            if ($callback !== null) {
                $callback($this);
            }
        }
        
        public function get(string $key): mixed { return $this->data[$key] ?? null; }
        public function set(string $key, mixed $value, int $ttl = 0): bool {
            $this->data[$key] = $value;
            return true;
        }
        public function del(string ...$keys): int {
            $count = 0;
            foreach ($keys as $k) {
                if (isset($this->data[$k])) { unset($this->data[$k]); $count++; }
            }
            return $count;
        }
        public function exists(string $key): bool { return isset($this->data[$key]); }
        public function expire(string $key, int $ttl): bool { return true; }
        public function ttl(string $key): int { return -1; }
        
        public function hGet(string $key, string $field): mixed { return $this->data[$key][$field] ?? null; }
        public function hSet(string $key, string $field, mixed $value): bool {
            if (!isset($this->data[$key])) $this->data[$key] = [];
            $this->data[$key][$field] = $value;
            return true;
        }
        public function hDel(string $key, string ...$fields): int { return 0; }
        public function hGetAll(string $key): array { return $this->data[$key] ?? []; }
        
        public function lPush(string $key, mixed ...$values): int {
            if (!isset($this->data[$key])) $this->data[$key] = [];
            array_unshift($this->data[$key], ...$values);
            return count($this->data[$key]);
        }
        public function rPush(string $key, mixed ...$values): int {
            if (!isset($this->data[$key])) $this->data[$key] = [];
            array_push($this->data[$key], ...$values);
            return count($this->data[$key]);
        }
        public function lPop(string $key): mixed { return array_shift($this->data[$key]); }
        public function rPop(string $key): mixed { return array_pop($this->data[$key]); }
        public function lLen(string $key): int { return count($this->data[$key] ?? []); }
        public function lRange(string $key, int $start, int $stop): array {
            $items = $this->data[$key] ?? [];
            if ($start < 0) {
                $start = max(0, count($items) + $start);
            }
            if ($stop < 0) {
                $stop = count($items) + $stop;
            }
            return array_slice($items, $start, max(0, $stop - $start + 1));
        }
        public function lRem(string $key, mixed $value, int $count = 0): int {
            $items = $this->data[$key] ?? [];
            $indexes = [];
            foreach ($items as $index => $item) {
                if ($item === $value) {
                    $indexes[] = $index;
                }
            }
            if ($count < 0) {
                $indexes = array_slice(array_reverse($indexes), 0, -$count);
            } elseif ($count > 0) {
                $indexes = array_slice($indexes, 0, $count);
            }
            foreach ($indexes as $index) {
                unset($items[$index]);
            }
            $this->data[$key] = array_values($items);
            return count($indexes);
        }
        public function rPopLPush(string $source, string $destination): mixed {
            $value = $this->rPop($source);
            if ($value === false) {
                return false;
            }
            $this->rPush($destination, $value);
            return $value;
        }

        public function zAdd(string $key, int|float $score, mixed $member): int {
            $existed = isset($this->zsets[$key][$member]);
            $this->zsets[$key][$member] = (float)$score;
            return $existed ? 0 : 1;
        }
        public function zRangeByScore(string $key, string $min, string $max, array $options = []): array {
            $entries = $this->zsets[$key] ?? [];
            $filtered = [];
            foreach ($entries as $member => $score) {
                if (($min === '-inf' || $score >= (float)$min) && ($max === '+inf' || $score <= (float)$max)) {
                    $filtered[$member] = $score;
                }
            }
            asort($filtered);
            $members = array_keys($filtered);
            if (isset($options['limit'])) {
                $members = array_slice($members, (int)$options['limit'][0], (int)$options['limit'][1]);
            }
            return $members;
        }
        public function zRem(string $key, mixed ...$members): int {
            $removed = 0;
            foreach ($members as $member) {
                if (isset($this->zsets[$key][$member])) {
                    unset($this->zsets[$key][$member]);
                    $removed++;
                }
            }
            return $removed;
        }
        
        public function sAdd(string $key, mixed ...$members): int { return 0; }
        public function sMembers(string $key): array { return []; }
        public function sRem(string $key, mixed ...$members): int { return 0; }
        
        public function incr(string $key): int {
            $this->data[$key] = ($this->data[$key] ?? 0) + 1;
            return $this->data[$key];
        }
        public function incrBy(string $key, int $increment): int {
            $this->data[$key] = ($this->data[$key] ?? 0) + $increment;
            return $this->data[$key];
        }
        public function decr(string $key): int {
            $this->data[$key] = ($this->data[$key] ?? 0) - 1;
            return $this->data[$key];
        }
        public function decrBy(string $key, int $decrement): int {
            $this->data[$key] = ($this->data[$key] ?? 0) - $decrement;
            return $this->data[$key];
        }
        
        public function pipeline(callable $callback): array { return []; }
        public function multi(): void {}
        public function exec(): array { return []; }
        public function discard(): void {}
    };
    
    // 连接测试
    assert($redis->connect('127.0.0.1', 6379) === true);
    assert($redis->isConnected() === true);
    
    // String operations
    $redis->set('name', 'John');
    assert($redis->get('name') === 'John');
    assert($redis->exists('name') === true);
    
    $redis->del('name');
    assert($redis->get('name') === null);
    assert($redis->exists('name') === false);
    
    // TTL
    assert($redis->ttl('name') === -1);
    
    // Counter
    assert($redis->incr('counter') === 1);
    assert($redis->incr('counter') === 2);
    assert($redis->decr('counter') === 1);
    assert($redis->incrBy('counter', 10) === 11);
    assert($redis->decrBy('counter', 5) === 6);
    
    // Hash
    $redis->hSet('user:1', 'name', 'Alice');
    $redis->hSet('user:1', 'email', 'alice@example.com');
    assert($redis->hGet('user:1', 'name') === 'Alice');
    assert($redis->hGet('user:1', 'email') === 'alice@example.com');
    $all = $redis->hGetAll('user:1');
    assert($all['name'] === 'Alice');
    assert($all['email'] === 'alice@example.com');
    
    // List
    $redis->lPush('queue', 'task1');
    $redis->lPush('queue', 'task2');
    assert($redis->lLen('queue') === 2);
    assert($redis->lPop('queue') === 'task2');
    assert($redis->rPop('queue') === 'task1');
    
    // List reliability primitives
    $redis->rPush('reliable', 'a', 'b', 'c');
    assert($redis->lRem('reliable', 'b', 1) === 1);
    assert($redis->rPopLPush('reliable', 'processing') === 'c');
    assert($redis->lRange('processing', 0, -1) === ['c']);
    assert($redis->lRem('processing', 'c', 1) === 1);

    // Sorted set primitives
    assert($redis->zAdd('delayed', 10, 'a') === 1);
    assert($redis->zAdd('delayed', 20, 'b') === 1);
    assert($redis->zRangeByScore('delayed', '-inf', '15') === ['a']);
    assert($redis->zRem('delayed', 'a') === 1);

    $released = false;
    $redis->setReleaseCallback(function () use (&$released) { $released = true; });
    $redis->release();
    assert($released === true);

    // Disconnect
    $redis->disconnect();
    assert($redis->isConnected() === false);
    
    echo "   ✓ All Redis interface tests passed\n";
    $passed++;
} catch (\Throwable $e) {
    echo "   ✗ Failed: " . $e->getMessage() . "\n";
    $failed++;
}

// Test 2: Redis broadcast driver
echo "2. Redis broadcast driver\n";
try {
    $published = [];
    $pubsub = new class($published) implements \BoxPHP\Redis\Redis\PubSubInterface {
        public function __construct(public array &$published) {}
        public function publish(string $channel, string $message): int
        {
            $this->published[] = [$channel, $message];
            return 1;
        }
    };

    $driver = new \BoxPHP\Redis\Broadcast\RedisBroadcastDriver($pubsub, 'boxphp_test');
    $driver->publish('posts.7', ['type' => 'comment.created', 'id' => 12]);
    assert($published[0][0] === 'boxphp_test:posts.7');
    $decoded = json_decode($published[0][1], true, 512, JSON_THROW_ON_ERROR);
    assert($decoded['channel'] === 'posts.7');
    assert($decoded['payload']['id'] === 12);

    $rejected = false;
    try {
        $driver->publish("bad\r\nchannel", []);
    } catch (\InvalidArgumentException) {
        $rejected = true;
    }
    assert($rejected);

    echo "   ✓ Redis broadcast driver tests passed\n";
    $passed++;
} catch (\Throwable $e) {
    echo "   ✗ Failed: " . $e->getMessage() . "\n";
    $failed++;
}

echo "\n=== Results: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
