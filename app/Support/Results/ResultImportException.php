<?php

namespace App\Support\Results;

class ResultImportException extends \RuntimeException
{
    /** @param string[] $errors */
    public function __construct(public readonly array $errors, string $message = 'The file could not be imported.')
    {
        parent::__construct($message);
    }

    /** First N errors as a readable block (the UI can't show hundreds). */
    public function summary(int $limit = 12): string
    {
        $lines = array_slice($this->errors, 0, $limit);
        $more = count($this->errors) - count($lines);
        if ($more > 0) {
            $lines[] = "…and {$more} more problem" . ($more === 1 ? '' : 's') . '.';
        }

        return implode("\n", $lines);
    }
}
