<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Qpdf;

use Olama\PdfTools\Support\Settings;

class QpdfRunner {
    /**
     * Run a QPDF command.
     *
     * @param array $cmd The command arguments (e.g. ['qpdf', '--check', 'file.pdf'])
     * @param string|null $passwordToRedact Optional password string to redact from stdout/stderr/logs
     * @param int|null $timeoutSeconds Optional timeout in seconds
     * @return ProcessResult
     */
    public static function run( array $cmd, ?string $passwordToRedact = null, ?int $timeoutSeconds = null ): ProcessResult {
        if ( null === $timeoutSeconds ) {
            $timeoutSeconds = (int) Settings::get( 'worker_timeout' );
        }

        $startTime = microtime( true );
        $isTimeout = false;
        $isTerminated = false;
        $stdout = '';
        $stderr = '';

        $descriptors = [
            0 => [ 'pipe', 'r' ], // stdin
            1 => [ 'pipe', 'w' ], // stdout
            2 => [ 'pipe', 'w' ], // stderr
        ];

        // Ensure we don't pass raw environments
        $process = @proc_open( $cmd, $descriptors, $pipes );
        $usedFallback = false;

        if ( ! is_resource( $process ) ) {
            // Fallback for restricted hosts: format as escaped shell string
            $escapedCmd = implode( ' ', array_map( 'escapeshellarg', $cmd ) );
            $process = @proc_open( $escapedCmd, $descriptors, $pipes );
            $usedFallback = true;
            if ( ! is_resource( $process ) ) {
                $endTime = microtime( true );
                return new ProcessResult( -1, '', 'Failed to execute proc_open.', $startTime, $endTime );
            }
        }

        // Close stdin immediately as we don't write to it
        fclose( $pipes[0] );

        // Set output pipes to non-blocking to prevent deadlock
        stream_set_blocking( $pipes[1], false );
        stream_set_blocking( $pipes[2], false );

        $timeout = (float) $timeoutSeconds;

        while ( true ) {
            $read = [ $pipes[1], $pipes[2] ];
            $write = null;
            $except = null;

            $elapsed = microtime( true ) - $startTime;
            $remaining = $timeout - $elapsed;

            if ( $remaining <= 0 ) {
                $isTimeout = true;
                break;
            }

            $sec = (int) $remaining;
            $usec = (int) ( ( $remaining - $sec ) * 1000000 );

            // Avoid passing 0 to stream_select which can block or fail
            if ( $sec === 0 && $usec < 1000 ) {
                $usec = 1000;
            }

            $numChanged = @stream_select( $read, $write, $except, $sec, $usec );

            if ( false === $numChanged ) {
                break;
            }

            if ( $numChanged > 0 ) {
                foreach ( $read as $stream ) {
                    $data = fread( $stream, 8192 );
                    if ( false !== $data && '' !== $data ) {
                        if ( $stream === $pipes[1] ) {
                            $stdout .= $data;
                        } else {
                            $stderr .= $data;
                        }
                    }
                }
            }

            if ( feof( $pipes[1] ) && feof( $pipes[2] ) ) {
                break;
            }
        }

        // Handle process termination if timed out
        $status = proc_get_status( $process );
        if ( $status['running'] ) {
            if ( $isTimeout ) {
                @proc_terminate( $process );
                $isTerminated = true;
            }
        }

        // Read remaining buffers
        $stdout .= stream_get_contents( $pipes[1] );
        $stderr .= stream_get_contents( $pipes[2] );

        fclose( $pipes[1] );
        fclose( $pipes[2] );

        $exitCode = proc_close( $process );
        $endTime = microtime( true );

        // If timed out, override exit code
        if ( $isTimeout ) {
            $exitCode = -1;
        }

        // Redact passwords and paths
        $stdout = self::redact( $stdout, $passwordToRedact );
        $stderr = self::redact( $stderr, $passwordToRedact );

        if ( $usedFallback ) {
            $stderr .= "\n[Diagnostic Notice: Executed using shell escape fallback.]";
        }

        return new ProcessResult(
            $exitCode,
            $stdout,
            $stderr,
            $startTime,
            $endTime,
            $isTimeout,
            $isTerminated
        );
    }

    /**
     * Redact sensitive details from text.
     */
    public static function redact( string $text, ?string $password ): string {
        if ( empty( $text ) ) {
            return $text;
        }

        // 1. Redact password if provided
        if ( ! empty( $password ) ) {
            $text = str_replace( $password, '[REDACTED_PASSWORD]', $text );
        }

        // 2. Redact system/webroot absolute path segments
        $webroot = ABSPATH;
        $webrootParent = dirname( $webroot );
        
        $text = str_replace( $webroot, '[WP_ROOT]/', $text );
        $text = str_replace( $webrootParent, '[WP_PARENT]', $text );
        $text = str_replace( sys_get_temp_dir(), '[TEMP_DIR]', $text );

        // Redact any parameters like "--password=..." in outputs
        $text = preg_replace( '/--password=\S+/i', '--password=[REDACTED]', $text );
        $text = preg_replace( '/--password-file=\S+/i', '--password-file=[REDACTED]', $text );

        return $text;
    }
}
