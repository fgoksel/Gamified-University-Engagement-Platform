<?php

namespace App\Imports;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;

/**
 * A list of students as a CSV file with a "Neptun Code" column (Task #85), for example a
 * Neptun or Moodle export. Other columns are ignored. The file is read straight away with
 * the same reader as the other imports, so the organiser sees the result before anything
 * is saved.
 */
final class NeptunCodeFile
{
    /** More than any event list. A bigger file is a whole register and should be split. */
    public const MAX_ROWS = 5000;

    /** The code column: "Neptun Code", or "Neptun kód" from a Hungarian Neptun export. */
    private const COLUMNS = ['neptun_code', 'neptun_kod'];

    /**
     * The rows that are not blank, in file order. The first data row is line 2.
     *
     * @return list<array{line: int, code: string}> The code in upper case; empty when the cell is empty.
     *
     * @throws ValidationException when the file cannot be used at all
     */
    public static function read(UploadedFile $file): array
    {
        $heading = self::headingLine($file);

        if (trim($heading) === '') {
            throw ValidationException::withMessages(['file' => __('imports.neptun.the_file_is_empty')]);
        }

        // Counted before reading, so a huge file is refused at once instead of being read for minutes.
        if (self::lineCount($file) > self::MAX_ROWS + 1) {
            throw self::tooManyRows();
        }

        $settings = ['delimiter' => CsvDelimiter::fromHeading($heading)];
        $rows = [];

        try {
            $headings = Excel::toArray(new CsvHeadingsImport($settings), $file, null, ExcelFormat::CSV)[0][0] ?? [];
            $column = collect(self::COLUMNS)->first(fn (string $name) => in_array($name, $headings, true));

            if ($column === null) {
                throw ValidationException::withMessages(['file' => __('imports.neptun.the_first_line')]);
            }

            Excel::import(new CsvRowsImport(function (array $row, int $line) use ($column, &$rows) {
                $rows[] = ['line' => $line, 'code' => Str::upper(trim((string) ($row[$column] ?? '')))];
            }, $settings), $file, null, ExcelFormat::CSV);
        } catch (SpreadsheetException) {
            throw ValidationException::withMessages(['file' => __('imports.neptun.the_file_could')]);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('imports.neptun.the_file_has_no_neptun')]);
        }

        // The quick count above may miss a last line without a line break, or old line endings.
        if (count($rows) > self::MAX_ROWS) {
            throw self::tooManyRows();
        }

        return $rows;
    }

    /**
     * Neptun codes pasted from an e-mail or a chat (Sprint 5, U18): one per line, or separated by commas,
     * semicolons or spaces. Each code is a row; its line is its place in the list, so the check step
     * reads the same as for a file.
     *
     * @return list<array{line: int, code: string}>
     *
     * @throws ValidationException
     */
    public static function fromText(string $text): array
    {
        $codes = array_values(array_filter(
            preg_split('/[\s,;]+/u', $text) ?: [],
            fn (string $code) => $code !== '',
        ));

        if ($codes === []) {
            throw ValidationException::withMessages(['codes' => __('imports.neptun.paste_at_least_one')]);
        }

        if (count($codes) > self::MAX_ROWS) {
            throw self::tooManyRows('codes');
        }

        return array_map(fn (string $code, int $index) => ['line' => $index + 1, 'code' => Str::upper($code)], $codes, array_keys($codes));
    }

    private static function tooManyRows(string $field = 'file'): ValidationException
    {
        return ValidationException::withMessages([$field => __('imports.neptun.too_many_rows', ['max' => number_format(self::MAX_ROWS)])]);
    }

    private static function headingLine(UploadedFile $file): string
    {
        $handle = fopen($file->getRealPath(), 'r');
        $line = $handle ? (string) fgets($handle) : '';

        if ($handle) {
            fclose($handle);
        }

        return $line;
    }

    private static function lineCount(UploadedFile $file): int
    {
        $handle = fopen($file->getRealPath(), 'r');
        $lines = 0;

        while ($handle && ! feof($handle)) {
            $lines += substr_count((string) fread($handle, 65536), "\n");
        }

        if ($handle) {
            fclose($handle);
        }

        return $lines;
    }
}
