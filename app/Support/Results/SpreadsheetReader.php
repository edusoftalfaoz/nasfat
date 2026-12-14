<?php

namespace App\Support\Results;

use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ODS\Options as OdsOptions;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use ZipArchive;

/**
 * Reads the first sheet of a CSV, Excel (.xlsx) or OpenDocument (.ods) file into plain rows.
 *
 * The format is detected from the file's CONTENT, not its name or browser-reported MIME type, because
 * people rename files and Windows reports .csv as "application/vnd.ms-excel".
 */
class SpreadsheetReader
{
    /**
     * @return array<int, array{row:int, cells:array<int, string>}> non-empty rows with their real sheet row number
     */
    public function read(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ResultImportException(['The uploaded file could not be read. Please upload it again.']);
        }

        $format = $this->detect($path);
        $cleanup = null;

        try {
            if ($format === 'csv') {
                [$path, $delimiter, $cleanup] = $this->prepareCsv($path);
                $options = new CsvOptions();
                $options->FIELD_DELIMITER = $delimiter;
                $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
                $reader = new CsvReader($options);
            } elseif ($format === 'xlsx') {
                $options = new XlsxOptions();
                $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
                $reader = new XlsxReader($options);
            } else {
                $options = new OdsOptions();
                $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
                $reader = new OdsReader($options);
            }

            return $this->collect($reader, $path);
        } catch (ResultImportException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new ResultImportException(['This file looks damaged or is not a valid spreadsheet. Re-download the template, fill it in and try again.']);
        } finally {
            if ($cleanup && is_file($cleanup)) {
                @unlink($cleanup);
            }
        }
    }

    public function detect(string $path): string
    {
        $head = (string) file_get_contents($path, false, null, 0, 8);

        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            throw new ResultImportException([
                'This is an old Excel 97-2003 (.xls) file, which cannot be read. In Excel choose File → Save As → "Excel Workbook (.xlsx)" (or CSV) and upload that instead.',
            ]);
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            $zip = new ZipArchive();
            if ($zip->open($path) === true) {
                $isXlsx = $zip->locateName('xl/workbook.xml') !== false;
                $isOds = $zip->locateName('content.xml') !== false;
                $zip->close();
                if ($isXlsx) {
                    return 'xlsx';
                }
                if ($isOds) {
                    return 'ods';
                }
            }

            throw new ResultImportException(['This archive is not an Excel or OpenDocument spreadsheet. Upload a .xlsx, .ods or .csv file.']);
        }

        if (str_starts_with($head, '%PDF')) {
            throw new ResultImportException(['A PDF cannot be imported. Upload the filled-in Excel (.xlsx) or CSV template.']);
        }

        return 'csv';
    }

    /** Normalise encoding (UTF-8 BOM / Windows-1252) and sniff the delimiter. Returns [path, delimiter, tmpToDelete|null]. */
    private function prepareCsv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $tmp = null;

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
            $dirty = true;
        }
        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
            $dirty = true;
        } elseif (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252'); // typical for Excel "CSV (Comma delimited)" on Windows
            $dirty = true;
        }

        // Excel in many locales saves CSV with ';' (or tabs). Pick whichever is most frequent in the first line.
        $firstLine = strtok($raw, "\r\n") ?: '';
        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = array_key_first($counts);
        if ($counts[$delimiter] === 0) {
            $delimiter = ',';
        }

        if (! empty($dirty)) {
            $tmp = tempnam(sys_get_temp_dir(), 'csv');
            file_put_contents($tmp, $raw);
            $path = $tmp;
        }

        return [$path, $delimiter, $tmp];
    }

    private function collect(ReaderInterface $reader, string $path): array
    {
        $rows = [];
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $number => $row) {
                $cells = array_map(fn ($c) => $this->cell($c), $row->toArray());

                while ($cells && end($cells) === '') {
                    array_pop($cells);
                }
                if ($cells === []) {
                    continue; // blank line
                }

                $rows[] = ['row' => (int) $number, 'cells' => $cells];
            }
            break; // first sheet only
        }

        $reader->close();

        return $rows;
    }

    private function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            is_float($value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.'),
            default => trim((string) $value),
        };
    }
}
