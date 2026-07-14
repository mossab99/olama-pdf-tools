<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Qpdf;

class ProcessResult {
    public int $exitCode;
    public string $stdout;
    public string $stderr;
    public float $startTime;
    public float $endTime;
    public float $duration;
    public bool $isTimeout;
    public bool $isTerminated;

    public function __construct(
        int $exitCode,
        string $stdout,
        string $stderr,
        float $startTime,
        float $endTime,
        bool $isTimeout = false,
        bool $isTerminated = false
    ) {
        $this->exitCode = $exitCode;
        $this->stdout = $stdout;
        $this->stderr = $stderr;
        $this->startTime = $startTime;
        $this->endTime = $endTime;
        $this->duration = $endTime - $startTime;
        $this->isTimeout = $isTimeout;
        $this->isTerminated = $isTerminated;
    }

    /**
     * Was execution successful?
     */
    public function isSuccess(): bool {
        // QPDF uses exit code 3 for a successful operation that emitted warnings.
        return in_array( $this->exitCode, [ 0, 3 ], true ) && ! $this->isTimeout;
    }
}
