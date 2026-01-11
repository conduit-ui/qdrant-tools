<?php

declare(strict_types=1);

namespace App\Commands;

use App\Integrations\Qdrant\QdrantConnector;
use App\Integrations\Qdrant\Requests\CreateCollection;
use App\Integrations\Qdrant\Requests\GetCollectionInfo;
use App\Integrations\Qdrant\Requests\UpsertPoints;
use LaravelZero\Framework\Commands\Command;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\progress;

class ImportCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'qdrant:import
                            {file : JSON file to import from}
                            {--collection= : Target collection name (overrides file metadata)}
                            {--host= : Qdrant host (overrides config)}
                            {--port= : Qdrant port (overrides config)}
                            {--api-key= : Qdrant API key (overrides config)}
                            {--secure : Use HTTPS}
                            {--batch-size=100 : Number of points per batch}
                            {--create : Create collection if it does not exist}
                            {--vector-size=384 : Vector size for new collection}';

    /**
     * @var string
     */
    protected $description = 'Import points from a JSON file into a Qdrant collection';

    public function handle(): int
    {
        $file = $this->argument('file');
        $batchSize = (int) $this->option('batch-size');
        $shouldCreate = $this->option('create');
        $vectorSize = (int) $this->option('vector-size');

        if (! file_exists($file)) {
            $this->error("File '{$file}' not found.");

            return self::FAILURE;
        }

        $content = file_get_contents($file);
        $data = json_decode($content, true);

        if ($data === null) {
            $this->error('Invalid JSON file.');

            return self::FAILURE;
        }

        $collection = $this->option('collection') ?? $data['collection'] ?? null;

        if (! $collection) {
            $this->error('No collection name specified. Use --collection or ensure the file contains collection metadata.');

            return self::FAILURE;
        }

        $points = $data['points'] ?? [];
        $totalPoints = count($points);

        if ($totalPoints === 0) {
            $this->warn('No points found in the file.');

            return self::SUCCESS;
        }

        // Check if points have vectors
        $hasVectors = isset($points[0]['vector']) && $points[0]['vector'] !== null;

        if (! $hasVectors) {
            $this->error('Import requires points with vectors. Export with --with-vectors flag.');

            return self::FAILURE;
        }

        // Detect vector size from first point
        $detectedVectorSize = count($points[0]['vector']);
        if ($detectedVectorSize > 0) {
            $vectorSize = $detectedVectorSize;
        }

        $connector = $this->getConnector();

        // Check if collection exists
        $infoResponse = $connector->send(new GetCollectionInfo($collection));

        if (! $infoResponse->successful()) {
            if ($shouldCreate) {
                $this->info("Creating collection '{$collection}' with vector size {$vectorSize}...");
                $createResponse = $connector->send(new CreateCollection($collection, $vectorSize));

                if (! $createResponse->successful()) {
                    $this->error('Failed to create collection: '.$createResponse->status());

                    return self::FAILURE;
                }
            } else {
                $this->error("Collection '{$collection}' does not exist. Use --create to create it.");

                return self::FAILURE;
            }
        }

        $this->info("Importing {$totalPoints} points into '{$collection}'...");

        $chunks = array_chunk($points, $batchSize);
        $importedCount = 0;
        $failedCount = 0;

        $progress = progress(
            label: 'Importing points',
            steps: count($chunks),
        );

        $progress->start();

        foreach ($chunks as $chunk) {
            /** @var array<int, array{id: string|int, vector: array<float>, payload?: array<string, mixed>}> $formattedPoints */
            $formattedPoints = [];

            foreach ($chunk as $point) {
                $formattedPoints[] = [
                    'id' => $point['id'],
                    'vector' => $point['vector'],
                    'payload' => $point['payload'] ?? [],
                ];
            }

            $response = $connector->send(new UpsertPoints($collection, $formattedPoints));

            if ($response->successful()) {
                $importedCount += count($chunk);
            } else {
                $failedCount += count($chunk);
            }

            $progress->advance();
        }

        $progress->finish();

        $this->newLine();
        $this->info("Imported {$importedCount} points into '{$collection}'");

        if ($failedCount > 0) {
            $this->warn("{$failedCount} points failed to import.");
        }

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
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
