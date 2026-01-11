<?php

declare(strict_types=1);

namespace App\Commands;

use App\Integrations\Qdrant\QdrantConnector;
use App\Integrations\Qdrant\Requests\DeletePoints;
use App\Integrations\Qdrant\Requests\GetCollectionInfo;
use LaravelZero\Framework\Commands\Command;

use function Laravel\Prompts\confirm;

class DeleteCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'qdrant:delete
                            {collection : The collection name}
                            {--ids= : Comma-separated list of point IDs to delete}
                            {--filter= : JSON filter for selective delete}
                            {--host= : Qdrant host (overrides config)}
                            {--port= : Qdrant port (overrides config)}
                            {--api-key= : Qdrant API key (overrides config)}
                            {--secure : Use HTTPS}
                            {--force : Skip confirmation prompt}';

    /**
     * @var string
     */
    protected $description = 'Delete points from a Qdrant collection by IDs or filter';

    public function handle(): int
    {
        $collection = $this->argument('collection');
        $idsOption = $this->option('ids');
        $filterJson = $this->option('filter');
        $force = $this->option('force');

        if (! $idsOption && ! $filterJson) {
            $this->error('You must specify either --ids or --filter for deletion.');

            return self::FAILURE;
        }

        if ($idsOption && $filterJson) {
            $this->error('Cannot use both --ids and --filter at the same time.');

            return self::FAILURE;
        }

        /** @var array<string|int>|null $ids */
        $ids = null;
        /** @var array<string, mixed>|null $filter */
        $filter = null;

        if ($idsOption) {
            $ids = array_map('trim', explode(',', $idsOption));
            // Try to parse as integers if they look like numbers
            $ids = array_map(function ($id) {
                if (is_numeric($id)) {
                    return (int) $id;
                }

                return $id;
            }, $ids);
        }

        if ($filterJson) {
            $filter = json_decode($filterJson, true);

            if ($filter === null) {
                $this->error('Invalid JSON filter provided.');

                return self::FAILURE;
            }
        }

        $connector = $this->getConnector();

        // Verify collection exists
        $infoResponse = $connector->send(new GetCollectionInfo($collection));
        if (! $infoResponse->successful()) {
            $this->error("Collection '{$collection}' not found.");

            return self::FAILURE;
        }

        // Show what will be deleted
        if ($ids !== null) {
            $this->info("Deleting ".count($ids)." point(s) from '{$collection}':");
            $this->line(implode(', ', array_slice($ids, 0, 10)));
            if (count($ids) > 10) {
                $this->line("... and ".(count($ids) - 10)." more");
            }
        } else {
            $this->info("Deleting points from '{$collection}' with filter:");
            $this->line(json_encode($filter, JSON_PRETTY_PRINT));
        }

        $this->newLine();

        if (! $force && ! confirm('Are you sure you want to delete these points?', default: false)) {
            $this->info('Deletion cancelled.');

            return self::SUCCESS;
        }

        $response = $connector->send(new DeletePoints($collection, $ids, $filter));

        if (! $response->successful()) {
            $this->error('Failed to delete points: '.$response->status());
            $this->line(json_encode($response->json(), JSON_PRETTY_PRINT));

            return self::FAILURE;
        }

        $result = $response->json();
        $status = $result['status'] ?? 'unknown';

        if ($status === 'ok') {
            $this->info('Points deleted successfully.');
        } else {
            $this->warn("Delete operation completed with status: {$status}");
        }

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
