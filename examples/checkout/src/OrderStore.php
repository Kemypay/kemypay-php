<?php

declare(strict_types=1);

/**
 * @phpstan-type Order array{reference: string, session_id: string, status: string, paid_at: string|null}
 *
 * The "database" of the example: orders and processed webhook events in a JSON file, with a file lock (the PHP
 * built-in server runs every request on its own). Use your real database in production.
 */
final class OrderStore
{
    private string $file;

    public function __construct(string $directory)
    {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create ' . $directory);
        }
        $this->file = $directory . '/store.json';
    }

    /**
     * @return Order|null
     */
    public function find(string $reference): ?array
    {
        return $this->read()['orders'][$reference] ?? null;
    }

    /**
     * @param Order $order
     */
    public function save(string $reference, array $order): void
    {
        $this->update(static function (array $data) use ($reference, $order): array {
            $data['orders'][$reference] = $order;

            return $data;
        });
    }

    /** Remembers an event id; false if it was already processed (a webhook can be delivered more than once). */
    public function markEventProcessed(string $eventId): bool
    {
        $isNew = false;
        $this->update(static function (array $data) use ($eventId, &$isNew): array {
            $isNew = !isset($data['events'][$eventId]);
            $data['events'][$eventId] = date(DATE_ATOM);

            return $data;
        });

        return $isNew;
    }

    /**
     * @return array{orders: array<string, Order>, events: array<string, string>}
     */
    private function read(): array
    {
        $raw = is_file($this->file) ? (string) file_get_contents($this->file) : '';

        return self::decode($raw);
    }

    /**
     * @param callable(array{orders: array<string, Order>, events: array<string, string>}): array{orders: array<string, Order>, events: array<string, string>} $change
     */
    private function update(callable $change): void
    {
        $handle = fopen($this->file, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Cannot open ' . $this->file);
        }
        try {
            flock($handle, LOCK_EX);
            $data = $change(self::decode((string) stream_get_contents($handle)));
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array{orders: array<string, Order>, events: array<string, string>}
     */
    private static function decode(string $raw): array
    {
        $data = json_decode($raw, true);
        $orders = [];
        $events = [];
        foreach (is_array($data) && is_array($data['orders'] ?? null) ? $data['orders'] : [] as $reference => $order) {
            if (is_array($order) && is_string($order['reference'] ?? null) && is_string($order['session_id'] ?? null) && is_string($order['status'] ?? null)) {
                $paidAt = $order['paid_at'] ?? null;
                $orders[(string) $reference] = [
                    'reference' => $order['reference'],
                    'session_id' => $order['session_id'],
                    'status' => $order['status'],
                    'paid_at' => is_string($paidAt) ? $paidAt : null,
                ];
            }
        }
        foreach (is_array($data) && is_array($data['events'] ?? null) ? $data['events'] : [] as $id => $at) {
            $events[(string) $id] = is_string($at) ? $at : '';
        }

        return ['orders' => $orders, 'events' => $events];
    }
}
