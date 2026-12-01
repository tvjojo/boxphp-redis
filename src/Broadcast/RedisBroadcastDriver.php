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

namespace BoxPHP\Redis\Broadcast;

use BoxPHP\Core\Broadcast\BroadcastDriver;
use BoxPHP\Redis\Redis\PubSubInterface;

final class RedisBroadcastDriver implements BroadcastDriver
{
    public function __construct(
        private PubSubInterface $redis,
        private string $namespace = 'boxphp'
    ) {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $this->namespace) !== 1) {
            throw new \InvalidArgumentException('Broadcast namespace is invalid');
        }
    }

    public function publish(string $channel, array $payload): void
    {
        if (!preg_match('/^[A-Za-z0-9_.:-]{1,192}$/D', $channel)) {
            throw new \InvalidArgumentException('Broadcast channel name is invalid');
        }

        $encoded = json_encode([
            'channel' => $channel,
            'payload' => $payload,
            'published_at' => time(),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (strlen($encoded) > 65536) {
            throw new \OverflowException('Broadcast payload exceeds 64 KiB');
        }

        $this->redis->publish($this->namespace . ':' . $channel, $encoded);
    }
}
