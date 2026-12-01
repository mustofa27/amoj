<?php

namespace App\Jobs;

use App\Models\PlagiarismRun;
use App\Services\Plagiarism\PlagiarismRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunPlagiarismScanJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $plagiarismRunId,
    ) {
        $this->onQueue('plagiarism');
    }

    public function handle(PlagiarismRunner $runner): void
    {
        $run = PlagiarismRun::find($this->plagiarismRunId);
        if (! $run) {
            return;
        }

        try {
            $runner->execute($run);
        } catch (Throwable $e) {
            $run->forceFill([
                'status' => 'failed',
                'summary_json' => [
                    'error_message' => $e->getMessage(),
                    'clusters' => [],
                ],
                'completed_at' => now(),
            ])->save();
        }
    }
}
