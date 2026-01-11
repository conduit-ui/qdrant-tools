<?php

declare(strict_types=1);

namespace App\Commands;

use App\Integrations\Qdrant\QdrantConnector;
use App\Integrations\Qdrant\Requests\CreateCollection;
use App\Integrations\Qdrant\Requests\GetCollectionInfo;
use App\Integrations\Qdrant\Requests\ScrollPoints;
use App\Integrations\Qdrant\Requests\UpsertPoints;
use LaravelZero\Framework\Commands\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\progress;

class SyncCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'qdrant:sync
                            {collection : The collection name to sync}
                            {--source-host= : Source Qdrant host}
                            {--source-port=6333 : Source Qdrant port}
                            {--source-api-key= : Source Qdrant API key}
                            {--source-secure : Use HTTPS for source}
                            {--dest-host= : Destination Qdrant host}
                            {--dest-port=6333 : Destination Qdrant port}
                            {--dest-api-key= : Destination Qdrant API key}
                            {--dest-secure : Use HTTPS for destination}
                            {--batch-size=100 : Number of points per batch}
                            {--dry-run : Show what would be synced without making changes}
                            {--create : Create destination collection if it does not exist}
                            {--filter= : JSON filter for selective sync}';

    /**
     * @var string
     */
    protected $description = 'Sync a collection from source Qdrant instance to destination';

    public function handle(): int
    {
        $collection = $this->argument('collection');
        $batchSize = (int) $this->option('batch-size');
        $dryRun = $this->option('dry-run');
        $shouldCreate = $this->option('create');
        $filterJson = $this->option('filter');

        /** @var array<string, mixed>|null $filter */
        $filter = $filterJson ? json_decode($filterJson, true) : null;

        if ($filterJson && $filter === null) {
            $this->error('Invalid JSON filter provided.');

            return self::FAILURE;
        }

        $source = $this->getSourceConnector();
        $dest = $this->getDestConnector();

        $this->info('Source: '.$source->resolveBaseUrl());
        $this->info('Destination: '.$dest->resolveBaseUrl());
        $this->newLine();

        // Verify source collection exists
        $sourceInfo = $source->send(new GetCollectionInfo($collection));
        if (! $sourceInfo->successful()) {
            $this->error("Source collection '{$collection}' not found.");

            return self::FAILURE;
        }

        $sourceData = $sourceInfo->json();
        $totalPoints = $sourceData['result']['points_count'] ?? 0;
        $vectorSize = $sourceData['result']['config']['params']['vectors']['size'] ?? 384;

        if ($totalPoints === 0) {
            $this->warn("Source collection '{$collection}' is empty.");

            return self::SUCCESS;
        }

        $this->info("Found {$totalPoints} points in source collection");

        // Check destination collection
        $destInfo = $dest->send(new GetCollectionInfo($collection));
        if (! $destInfo->successful()) {
            if ($shouldCreate) {
                if ($dryRun) {
                    $this->info("[DRY RUN] Would create collection '{$collection}' with vector size {$vectorSize}");
                } else {
                    $this->info("Creating collection '{$collection}' at destination...");
                    $createResponse = $dest->send(new CreateCollection($collection, $vectorSize));

                    if (! $createResponse->successful()) {
                        $this->error('Failed to create destination collection: '.$createResponse->status());

                        return self::FAILURE;
                    }
                }
            } else {
                $this->error("Destination collection '{$collection}' does not exist. Use --create to create it.");

                return self::FAILURE;
            }
        } else {
            $destData = $destInfo->json();
            $destPoints = $destData['result']['points_count'] ?? 0;
            $this->info("Destination collection has {$destPoints} existing points");
        }

        if ($dryRun) {
            $this->newLine();
            $this->info("[DRY RUN] Would sync {$totalPoints} points from source to destination");

            return self::SUCCESS;
        }

        if (! confirm("Proceed with syncing {$totalPoints} points?")) {
            $this->info('Sync cancelled.');

            return self::SUCCESS;
        }

        // Begin sync
        $this->newLine();
        $this->info("Syncing points...");

        $offset = null;
        $syncedCount = 0;
        $failedCount = 0;

        $progress = progress(
            label: 'Syncing points',
            steps: (int) ceil($totalPoints / $batchSize),
        );

        $progress->start();

        while (true) {
            $response = $source->send(
                new ScrollPoints(
                    $collection,
                    $batchSize,
                    $filter,
                    $offset,
                    true, // Include vectors for sync
                )
            );

            if (! $response->successful()) {
                $this->error('Failed to scroll source points: '.$response->status());

                return self::FAILURE;
            }

            $data = $response->json();
            $points = $data['result']['points'] ?? [];
            $nextOffset = $data['result']['next_page_offset'] ?? null;

            if (count($points) > 0) {
                /** @var array<int, array{id: string|int, vector: array<float>, payload?: array<string, mixed>}> $formattedPoints */
                $formattedPoints = [];

                foreach ($points as $point) {
                    $formattedPoints[] = [
                        'id' => $point['id'],
                        'vector' => $point['vector'],
                        'payload' => $point['payload'] ?? [],
                    ];
                }

                $upsertResponse = $dest->send(new UpsertPoints($collection, $formattedPoints));

                if ($upsertResponse->successful()) {
                    $syncedCount += count($points);
                } else {
                    $failedCount += count($points);
                }
            }

            $progress->advance();

            if ($nextOffset === null || count($points) === 0) {
                break;
            }

            $offset = $nextOffset;
        }

        $progress->finish();

        $this->newLine();
        $this->info("Synced {$syncedCount} points to destination");

        if ($failedCount > 0) {
            $this->warn("{$failedCount} points failed to sync.");
        }

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function getSourceConnector(): QdrantConnector
    {
        $config = config('qdrant.connections.local');

        return new QdrantConnector(
            host: $this->option('source-host') ?? $config['host'],
            port: (int) ($this->option('source-port') ?? $config['port']),
            apiKey: $this->option('source-api-key') ?? $config['api_key'] ?? null,
            secure: $this->option('source-secure') || ($config['secure'] ?? false),
        );
    }

    private function getDestConnector(): QdrantConnector
    {
        $config = config('qdrant.connections.remote');

        return new QdrantConnector(
            host: $this->option('dest-host') ?? $config['host'],
            port: (int) ($this->option('dest-port') ?? $config['port']),
            apiKey: $this->option('dest-api-key') ?? $config['api_key'] ?? null,
            secure: $this->option('dest-secure') || ($config['secure'] ?? false),
        );
    }
}
