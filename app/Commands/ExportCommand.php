<?php

declare(strict_types=1);

namespace App\Commands;

use App\Integrations\Qdrant\QdrantConnector;
use App\Integrations\Qdrant\Requests\GetCollectionInfo;
use App\Integrations\Qdrant\Requests\ScrollPoints;
use LaravelZero\Framework\Commands\Command;

use function Laravel\Prompts\progress;

class ExportCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'qdrant:export
                            {collection : The collection name to export}
                            {--output= : Output file path (default: {collection}.json)}
                            {--host= : Qdrant host (overrides config)}
                            {--port= : Qdrant port (overrides config)}
                            {--api-key= : Qdrant API key (overrides config)}
                            {--secure : Use HTTPS}
                            {--with-vectors : Include vectors in export}
                            {--batch-size=100 : Number of points per batch}
                            {--filter= : JSON filter for selective export}';

    /**
     * @var string
     */
    protected $description = 'Export all points from a Qdrant collection to a JSON file';

    public function handle(): int
    {
        $collection = $this->argument('collection');
        $output = $this->option('output') ?? "{$collection}.json";
        $batchSize = (int) $this->option('batch-size');
        $withVectors = $this->option('with-vectors');
        $filterJson = $this->option('filter');

        /** @var array<string, mixed>|null $filter */
        $filter = $filterJson ? json_decode($filterJson, true) : null;

        if ($filterJson && $filter === null) {
            $this->error('Invalid JSON filter provided.');

            return self::FAILURE;
        }

        $connector = $this->getConnector();

        // Get collection info to show stats
        $infoResponse = $connector->send(new GetCollectionInfo($collection));
        if (! $infoResponse->successful()) {
            $this->error("Collection '{$collection}' not found or not accessible.");

            return self::FAILURE;
        }

        $info = $infoResponse->json();
        $totalPoints = $info['result']['points_count'] ?? 0;

        if ($totalPoints === 0) {
            $this->warn("Collection '{$collection}' is empty.");

            return self::SUCCESS;
        }

        $this->info("Exporting {$totalPoints} points from '{$collection}'...");

        /** @var array<int, array<string, mixed>> $allPoints */
        $allPoints = [];
        $offset = null;
        $exportedCount = 0;

        $progress = progress(
            label: 'Exporting points',
            steps: (int) ceil($totalPoints / $batchSize),
        );

        $progress->start();

        while (true) {
            $response = $connector->send(
                new ScrollPoints(
                    $collection,
                    $batchSize,
                    $filter,
                    $offset,
                    $withVectors,
                )
            );

            if (! $response->successful()) {
                $this->error('Failed to scroll points: '.$response->status());

                return self::FAILURE;
            }

            $data = $response->json();
            $points = $data['result']['points'] ?? [];
            $nextOffset = $data['result']['next_page_offset'] ?? null;

            foreach ($points as $point) {
                $allPoints[] = [
                    'id' => $point['id'],
                    'payload' => $point['payload'] ?? [],
                    'vector' => $withVectors ? ($point['vector'] ?? null) : null,
                ];
                $exportedCount++;
            }

            $progress->advance();

            if ($nextOffset === null || count($points) === 0) {
                break;
            }

            $offset = $nextOffset;
        }

        $progress->finish();

        // Write to file
        $exportData = [
            'collection' => $collection,
            'exported_at' => now()->toIso8601String(),
            'total_points' => $exportedCount,
            'with_vectors' => $withVectors,
            'points' => $allPoints,
        ];

        $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        file_put_contents($output, json_encode($exportData, $jsonFlags));

        $this->newLine();
        $this->info("Exported {$exportedCount} points to '{$output}'");

        $fileSize = filesize($output);
        $this->line("File size: ".number_format($fileSize / 1024, 2)." KB");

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
