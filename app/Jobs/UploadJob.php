<?php

namespace App\Jobs;

use App\Events\ProgressEvent;
use App\Http\Resources\UploadResource;
use App\Models\Product;
use App\Models\Upload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\LazyCollection;

class UploadJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(protected string $filePath, protected int $uploadId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $upload = Upload::find($this->uploadId);

        if (!$upload) {
            return;
        }

        // Update status to processing
        $upload->update(['status' => 'processing']);

        event(new ProgressEvent([
            'type' => 'upload_progress',
            'message' => 'Preparing to import...',
            'progress' => 0,
            'upload' => UploadResource::make($upload),
        ], $this->uploadId));

        $processedRows = 0;
        $processedChunks = 0;
        $chunkSize = 1000;

        $this->readCsvRows($this->filePath)
            ->chunk($chunkSize)
            ->each(function ($chunk) use (&$processedRows, &$processedChunks, $upload) {
                // Clean non-UTF-8 characters and prepare data for upsert
                $data = $chunk->map(function ($row) {
                    return [
                        'unique_key' => data_get($row, '0'),
                        'product_title' => data_get($row, '1'),
                        'product_description' => data_get($row, '2'),
                        'style' => data_get($row, '3'),
                        'sanmar_mainframe_color' => data_get($row, '29'),
                        'size' => data_get($row, '19'),
                        'color_name' => data_get($row, '15'),
                        'piece_price' => data_get($row, '22'),
                    ];
                })->toArray();

                // UPSERT: Insert new records or update existing ones based on unique_key
                // This makes the upload idempotent - same file can be uploaded multiple times
                Product::upsert(
                    $data,
                    uniqueBy: ['unique_key'],
                    update: ['product_title', 'product_description', 'style', 'sanmar_mainframe_color', 'size', 'color_name', 'piece_price'],
                );

                $processedRows += $chunk->count();
                $processedChunks++;

                event(new ProgressEvent([
                    'type' => 'upload_progress',
                    'message' => "Processed {$processedRows} rows (chunk {$processedChunks})...",
                    'progress' => null, // No percentage since we don't know total
                    'processed' => $processedRows,
                    'chunks' => $processedChunks,
                    'upload' => UploadResource::make($upload),
                    'upload_id' => $this->uploadId,
                ], $this->uploadId));
            });

        // Update status to completed
        $upload->update(['status' => 'completed']);

        event(new ProgressEvent([
            'type' => 'upload_completed',
            'message' => "Import completed successfully! Processed {$processedRows} rows in {$processedChunks} chunks.",
            'progress' => 100,
            'processed' => $processedRows,
            'chunks' => $processedChunks,
            'upload' => UploadResource::make($upload),
            'upload_id' => $this->uploadId,
        ], $this->uploadId));
    }

    // Helper function to read CSV rows using a generator
    protected function readCsvRows($filePath): LazyCollection
    {
        if (($handle = fopen($filePath, 'r')) === FALSE) {
            throw new \Exception("Could not open the CSV file: {$filePath}");
        }

        return LazyCollection::make(function () use ($handle) {
            // Skip header row
            fgetcsv($handle);

            while (($data = fgetcsv($handle, null, ',')) !== false) {
                $data = array_map([$this, 'cleanupNonUtf8Strings'], $data);
                yield $data;
            }

            fclose($handle);
        });
    }

    protected function cleanupNonUtf8Strings($string)
    {
        return preg_replace('/[^\x20-\x7E]/', '', $string);
    }

    public function failed(\Throwable $exception)
    {
        event(new ProgressEvent([
            'type' => 'upload_failed',
            'message' => 'Upload failed: ' . $exception->getMessage(),
            'upload_id' => $this->uploadId,
        ], $this->uploadId));
    }
}
