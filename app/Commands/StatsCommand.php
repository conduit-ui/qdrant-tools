<?php

declare(strict_types=1);

namespace App\Commands;

use App\Integrations\Qdrant\QdrantConnector;
use App\Integrations\Qdrant\Requests\GetCollectionInfo;
use LaravelZero\Framework\Commands\Command;

class StatsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'qdrant:stats
                            {collection : The collection name to get stats for}
                            {--host= : Qdrant host (overrides config)}
                            {--port= : Qdrant port (overrides config)}
                            {--api-key= : Qdrant API key (overrides config)}
                            {--secure : Use HTTPS}
                            {--json : Output as JSON}';

    /**
     * @var string
     */
    protected $description = 'Show detailed statistics for a Qdrant collection';

    public function handle(): int
    {
        $collection = $this->argument('collection');
        $connector = $this->getConnector();

        $response = $connector->send(new GetCollectionInfo($collection));

        if (! $response->successful()) {
            $this->error("Collection '{$collection}' not found or not accessible.");

            return self::FAILURE;
        }

        $data = $response->json();
        $result = $data['result'] ?? [];

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info("Collection: {$collection}");
        $this->newLine();

        // General stats
        $this->table(
            ['Property', 'Value'],
            [
                ['Status', $result['status'] ?? 'unknown'],
                ['Points Count', number_format($result['points_count'] ?? 0)],
                ['Indexed Vectors', number_format($result['indexed_vectors_count'] ?? 0)],
                ['Segments', $result['segments_count'] ?? 'N/A'],
            ]
        );

        // Vector configuration
        $vectors = $result['config']['params']['vectors'] ?? [];
        if (! empty($vectors)) {
            $this->newLine();
            $this->info('Vector Configuration:');
            $this->table(
                ['Property', 'Value'],
                [
                    ['Size', $vectors['size'] ?? 'N/A'],
                    ['Distance', $vectors['distance'] ?? 'N/A'],
                    ['On Disk', isset($vectors['on_disk']) && $vectors['on_disk'] ? 'Yes' : 'No'],
                ]
            );
        }

        // Optimizer config
        $optimizer = $result['config']['optimizer_config'] ?? [];
        if (! empty($optimizer)) {
            $this->newLine();
            $this->info('Optimizer Configuration:');
            $this->table(
                ['Property', 'Value'],
                [
                    ['Default Segment Number', $optimizer['default_segment_number'] ?? 'N/A'],
                    ['Max Segment Size', $optimizer['max_segment_size'] ?? 'N/A'],
                    ['Memmap Threshold', $optimizer['memmap_threshold'] ?? 'N/A'],
                    ['Indexing Threshold', $optimizer['indexing_threshold'] ?? 'N/A'],
                    ['Flush Interval (sec)', $optimizer['flush_interval_sec'] ?? 'N/A'],
                ]
            );
        }

        // Payload schema
        $payloadSchema = $result['payload_schema'] ?? [];
        if (! empty($payloadSchema)) {
            $this->newLine();
            $this->info('Payload Schema:');

            /** @var array<int, array{string, string, string}> $schemaData */
            $schemaData = [];
            foreach ($payloadSchema as $field => $config) {
                $schemaData[] = [
                    $field,
                    $config['data_type'] ?? 'unknown',
                    json_encode($config['params'] ?? []),
                ];
            }

            $this->table(['Field', 'Type', 'Params'], $schemaData);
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
