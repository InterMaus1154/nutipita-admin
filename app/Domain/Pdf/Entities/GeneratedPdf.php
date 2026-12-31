<?php

namespace App\Domain\Pdf\Entities;

use App\Domain\Pdf\Exceptions\CannotGeneratePdfException;
use Barryvdh\DomPDF\PDF;
use Illuminate\Http\Response;
use Illuminate\Contracts\Filesystem\Factory as Filesystem;

class GeneratedPdf
{
    public function __construct(private PDF $loadedPdf, private string $filename, private Filesystem $filesystem)
    {
    }

    public function download(): Response
    {
        $filename = $this->getFilename();
        return $this->loadedPdf->download($filename);
    }

    public function stream(): Response
    {
        $filename = $this->getFilename();
        return $this->loadedPdf->stream($filename);
    }

    /**
     *
     * @param string $finalPath
     * @param bool $bindWithFilename - Whether to append the filename to the given path
     * @param string $disk
     * @param array<string, string> $metadata
     * @return string
     */
    public function saveToDisk(string $finalPath, bool $bindWithFilename = false, string $disk = 'local', array $metadata = []): string
    {
        $filename = $this->getFilename();
        if ($bindWithFilename) {
            if (str_ends_with($finalPath, '/') || str_starts_with($filename, '/')) {
                $resolvedPath = sprintf('%s%s', $finalPath, $filename);
            } else {
                $resolvedPath = sprintf('%s/%s', $finalPath, $filename);
            }
        } else {
            $resolvedPath = $finalPath;
        }

        try {
            $output = $this->loadedPdf->output();
            $this->filesystem->disk($disk)->put($resolvedPath, $output);
            return $resolvedPath;
        } catch (\Throwable $e) {
            $text = '';
            foreach ($metadata as $key => $value) {
                $text .= "$key:$value, ";
            }
            throw new CannotGeneratePdfException('Pdf saving failed to disk ' . $disk . ' ' . $text, previous: $e);
        }
    }

    private function getFilename(): string
    {
        $name = preg_replace('/\.pdf$/i', '', trim($this->filename)) ?? '';
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '-', $name) ?? '';
        $name = preg_replace('/\s+/u', '_', $name) ?? '';
        $name = preg_replace('/[-_]{2,}/', '_', $name) ?? '';
        $name = trim($name, ' .-_');
        $name = mb_substr($name, 0, 120);

        return ($name === '' ? 'document' : $name) . '.pdf';
    }

}
