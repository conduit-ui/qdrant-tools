<?php

declare(strict_types=1);

namespace App\Integrations\Qdrant\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

class DeletePoints extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  array<string|int>|null  $ids
     * @param  array<string, mixed>|null  $filter
     */
    public function __construct(
        private readonly string $collectionName,
        private readonly ?array $ids = null,
        private readonly ?array $filter = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/collections/{$this->collectionName}/points/delete?wait=true";
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        if ($this->ids !== null) {
            return [
                'points' => $this->ids,
            ];
        }

        if ($this->filter !== null) {
            return [
                'filter' => $this->filter,
            ];
        }

        return [];
    }
}
