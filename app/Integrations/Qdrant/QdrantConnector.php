<?php

declare(strict_types=1);

namespace App\Integrations\Qdrant;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;

class QdrantConnector extends Connector
{
    use AcceptsJson;

    public function __construct(
        protected readonly string $host,
        protected readonly int $port,
        protected readonly ?string $apiKey = null,
        protected readonly bool $secure = false,
    ) {}

    public function resolveBaseUrl(): string
    {
        $protocol = $this->secure ? 'https' : 'http';

        return "{$protocol}://{$this->host}:{$this->port}";
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
        ];

        if ($this->apiKey) {
            $headers['api-key'] = $this->apiKey;
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultConfig(): array
    {
        return [
            'timeout' => config('qdrant.timeout', 30),
        ];
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function isSecure(): bool
    {
        return $this->secure;
    }
}
