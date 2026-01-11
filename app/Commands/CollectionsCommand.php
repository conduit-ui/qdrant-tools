<?php

declare(strict_types=1);

namespace App\Commands;

use App\Integrations\Qdrant\QdrantConnector;
use App\Integrations\Qdrant\Requests\GetCollectionInfo;
use App\Integrations\Qdrant\Requests\ListCollections;
use LaravelZero\Framework\Commands\Command;

class CollectionsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'qdrant:collections
                            {--host= : Qdrant host (overrides config)}
                            {--port= : Qdrant port (overrides config)}
                            {--api-key= : Qdrant API key (overrides config)}
                            {--secure : Use HTTPS}
                            {--json : Output as JSON}';

    /**
     * @var string
     */
    protected $description = 'List all collections in a Qdrant instance';

    public function handle(): int
    {
        $connector = $this->getConnector();

        $response = $connector->send(new ListCollections());

        if (! $response->successful()) {
            $this->error('Failed to list collections: '.$response->status());

            return self::FAILURE;
        }

        $data = $response->json();
        $collections = $data['result']['collections'] ?? [];

        if (count($collections) === 0) {
            $this->info('No collections found.');

            return self::SUCCESS;
        }

        if ($this->option('json')) {
            $this->line(json_encode($collections, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info("Found ".count($collections)." collection(s):");
        $this->newLine();

        /** @var array<int, array{string, int|string, string}> $tableData */
        $tableData = [];

        foreach ($collections as $collection) {
            $name = $collection['name'];

            // Get detailed info for each collection
            $infoResponse = $connector->send(new GetCollectionInfo($name));

            if ($infoResponse->successful()) {
                $info = $infoResponse->json();
                $pointCount = $info['result']['points_count'] ?? 'N/A';
                $status = $info['result']['status'] ?? 'unknown';

                $tableData[] = [$name, $pointCount, $status];
            } else {
                $tableData[] = [$name, 'N/A', 'error'];
            }
        }

        $this->table(
            ['Collection', 'Points', 'Status'],
            $tableData
        );

        return self::SUCCESS;
    }

    private function getConnector(): QdrantConnector
    {
        $config = config('qdrant.connections.local');

        return new QdrantConnector(
            host: $this->option('host') ?? $config['host'],
            port: (int) ($this->option('port') ?? $config['port']),
            apiKey: $this->option('api-key') ?? $config['api_key'] ?? null,
            secure: $this->option('secure') || ($config['secure'] ?? false),
        );
    }
}
