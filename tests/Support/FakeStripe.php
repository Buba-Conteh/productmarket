<?php

declare(strict_types=1);

namespace Tests\Support;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

/**
 * Stands in for Stripe's HTTP layer so system-flow tests never reach Stripe,
 * even though the developer .env carries a real STRIPE_SECRET.
 *
 * Every request is recorded. Replies come from (in order): a one-shot queue
 * per URL path fragment, a persistent reply per path fragment, then a generic
 * successful object.
 */
final class FakeStripe implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}> */
    public array $calls = [];

    /** @var array<string, list<array{0: int, 1: array<string, mixed>}>> */
    private array $queued = [];

    /** @var array<string, array{0: int, 1: array<string, mixed>}> */
    private array $persistent = [];

    private static ?self $current = null;

    public static function install(): self
    {
        self::$current = new self;
        ApiRequestor::setHttpClient(self::$current);

        return self::$current;
    }

    /** The fake installed for the running test. */
    public static function current(): self
    {
        return self::$current ?? self::install();
    }

    public static function uninstall(): void
    {
        self::$current = null;
        ApiRequestor::setHttpClient(null);
    }

    /**
     * Reply once to the next request whose URL path contains $path.
     *
     * @param  array<string, mixed>  $body
     */
    public function replyOnce(string $path, array $body, int $status = 200): self
    {
        $this->queued[$path][] = [$status, $body];

        return $this;
    }

    /**
     * Reply to every request whose URL path contains $path (after one-shot replies).
     *
     * @param  array<string, mixed>  $body
     */
    public function replyAlways(string $path, array $body, int $status = 200): self
    {
        $this->persistent[$path] = [$status, $body];

        return $this;
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->calls[] = [
            'method' => strtoupper((string) $method),
            'url' => (string) $absUrl,
            'headers' => (array) $headers,
            'params' => is_array($params) ? $params : [],
        ];

        $path = (string) (parse_url((string) $absUrl, PHP_URL_PATH) ?? '');
        [$status, $body] = $this->replyFor($path);

        return [json_encode($body), $status, new CaseInsensitiveArray(['request-id' => 'req_fake'])];
    }

    /**
     * @return list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}>
     */
    public function callsTo(string $path, ?string $method = null): array
    {
        return array_values(array_filter(
            $this->calls,
            fn (array $call): bool => self::matches((string) parse_url($call['url'], PHP_URL_PATH), $path)
                && ($method === null || $call['method'] === strtoupper($method)),
        ));
    }

    /**
     * @param  array{headers: array<int, string>}  $call
     */
    public static function idempotencyKey(array $call): ?string
    {
        foreach ($call['headers'] as $header) {
            if (stripos($header, 'Idempotency-Key:') === 0) {
                return trim(substr($header, strlen('Idempotency-Key:')));
            }
        }

        return null;
    }

    /**
     * Whether a stubbed fragment answers this path. It must end at a path
     * boundary, so '/v1/balance' doesn't answer '/v1/balance_transactions'.
     */
    private static function matches(string $path, string $fragment): bool
    {
        $at = strpos($path, $fragment);

        if ($at === false) {
            return false;
        }

        $next = substr($path, $at + strlen($fragment), 1);

        return $next === '' || $next === '/' || ! preg_match('/[a-z0-9_]/i', $next);
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function replyFor(string $path): array
    {
        foreach (array_keys($this->queued) as $fragment) {
            if ($this->queued[$fragment] !== [] && self::matches($path, $fragment)) {
                return array_shift($this->queued[$fragment]);
            }
        }

        foreach ($this->persistent as $fragment => $reply) {
            if (self::matches($path, $fragment)) {
                return $reply;
            }
        }

        $n = count($this->calls);

        return [200, match (true) {
            str_contains($path, '/v1/transfers') => ['id' => "tr_fake_{$n}", 'object' => 'transfer'],
            str_contains($path, '/v1/refunds') => ['id' => "re_fake_{$n}", 'object' => 'refund', 'status' => 'succeeded'],
            default => ['id' => "obj_fake_{$n}", 'object' => 'unknown'],
        }];
    }
}
