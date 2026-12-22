<?php

/**
 * @copyright © Melograno Venture Studio. All rights reserved.
 * @licence   See LICENCE.md for license details.
 */

namespace WPDataTables\Infrastructure\Excel;

use WPDT\PhpOffice\PhpSpreadsheet\Cell\Cell;
use WPDT\PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use WPDT\PhpOffice\PhpSpreadsheet\Reader\Csv;
use WPDT\PhpOffice\PhpSpreadsheet\Reader\IReader;
use WPDT\PhpOffice\PhpSpreadsheet\Reader\Ods;
use WPDT\PhpOffice\PhpSpreadsheet\Reader\Xls;
use WPDT\PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use WPDT\PhpOffice\PhpSpreadsheet\Spreadsheet;
use WDTException;
use WPDataTables\Services\Tools\ToolsService;

/**
 * Isolates phpspreadsheet reader creation behind a seam.
 *
 * Inspects the file extension and returns the matching phpspreadsheet reader,
 * configuring the CSV delimiter from the `wdtCSVDelimiter` option (falling back
 * to auto-detection). The legacy `WPDataTable::createObjectReader()` static
 * method delegates here, so the existing callers (`WPDataTable`,
 * `WPDataTableCache`, `WDTSourceFile`) keep working unchanged.
 *
 * @package WPDataTables\Infrastructure\Excel
 */
class SpreadsheetReaderAdapter
{
    /** Supported formats, in the order the file name is matched against them. */
    private const FORMATS = ['xlsx', 'xls', 'ods', 'csv'];

    /** Leading bytes of the binary formats: ZIP for xlsx/ods, OLE compound file for xls. */
    private const SIGNATURES = [
        'xlsx' => "PK\x03\x04",
        'ods' => "PK\x03\x04",
        'xls' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
    ];

    /**
     * Spreadsheet format of a file path or URL, matched the same way as the reader.
     *
     * @param string $file
     *
     * @return string xlsx, xls, ods or csv
     * @throws WDTException
     */
    public function detectFormat($file)
    {
        foreach (self::FORMATS as $format) {
            if (strpos(strtolower($file), '.' . $format)) {
                return $format;
            }
        }

        throw new WDTException('File format not supported!');
    }

    /**
     * Create a reader depending on the file extension.
     *
     * @param string $file
     *
     * @return Csv|Ods|Xls|Xlsx|IReader
     * @throws WDTException
     */
    public function createReader($file)
    {
        return $this->createReaderForFormat($this->detectFormat($file), $file);
    }

    /**
     * Load a spreadsheet from a file body downloaded from a URL.
     *
     * The body is written to a file with the extension of $format, never one
     * taken from the URL, inside a randomly named owner-only directory in the
     * WordPress temp directory. Both are deleted whether or not the reader can
     * load the file.
     *
     * @param string $data   Downloaded file body.
     * @param string $format xlsx, xls, ods or csv, see detectFormat().
     *
     * @return Spreadsheet
     * @throws WDTException
     * @throws \WPDT\PhpOffice\PhpSpreadsheet\Reader\Exception
     */
    public function loadFromData($data, $format)
    {
        if (!in_array($format, self::FORMATS, true)) {
            throw new WDTException('File format not supported!');
        }
        if (isset(self::SIGNATURES[$format]) && strncmp($data, self::SIGNATURES[$format], strlen(self::SIGNATURES[$format])) !== 0) {
            /* translators: %s: spreadsheet format, e.g. XLSX */
            throw new WDTException(sprintf(esc_html__('File from provided URL is not a valid %s file.', 'wpdatatables'), strtoupper($format)));
        }

        // get_temp_dir() can be a shared /tmp where a new file is readable by other local users
        // (umask 0022), so the file goes into a directory that is owner-only from the start.
        $tempDir = trailingslashit(get_temp_dir()) . 'wdt-' . wp_generate_password(24, false);
        if (!@mkdir($tempDir, 0700)) {
            throw new WDTException(esc_html__('Could not create a temporary file for the file from provided URL.', 'wpdatatables'));
        }
        $tempFileName = $tempDir . '/spreadsheet.' . $format;
        try {
            if (file_put_contents($tempFileName, $data) === false) {
                throw new WDTException(esc_html__("File from provided URL is empty."));
            }

            return $this->loadReader($this->createReaderForFormat($format, $tempFileName), $tempFileName);
        } finally {
            // Also removes a partial file left by a failed write
            if (file_exists($tempFileName)) {
                unlink($tempFileName);
            }
            @rmdir($tempDir);
        }
    }

    /**
     * @param string $format xlsx, xls, ods or csv
     * @param string $file   Used to detect the CSV delimiter when none is set.
     *
     * @return Csv|Ods|Xls|Xlsx
     * @throws WDTException
     */
    private function createReaderForFormat($format, $file)
    {
        switch ($format) {
            case 'xlsx':
                return new Xlsx();
            case 'xls':
                return new Xls();
            case 'ods':
                return new Ods();
            case 'csv':
                $objReader = new Csv();
                $csvDelimiter = stripcslashes(get_option('wdtCSVDelimiter')) ? stripcslashes(get_option('wdtCSVDelimiter')) : ToolsService::detectCSVDelimiter($file);
                $objReader->setDelimiter($csvDelimiter);

                return $objReader;
            default:
                throw new WDTException('File format not supported!');
        }
    }

    /**
     * Load a workbook from an already configured reader.
     *
     * CSV cells stay as text. The default binder casts numeric-looking strings
     * to floats, so "5.000" becomes 5 and "4.500" becomes 4.5. A later pass
     * that treats "." as a thousands separator (number format 1.234,56) then
     * stores 5 and 45. The previous binder is restored after the load so
     * Excel/ODS readers in the same request keep numeric cells.
     *
     * @param IReader $reader
     * @param string  $file
     *
     * @return Spreadsheet
     */
    public function loadReader(IReader $reader, $file)
    {
        $previousBinder = Cell::getValueBinder();
        if ($reader instanceof Csv) {
            $binder = new StringValueBinder();
            // Keep real booleans and formulas; only stop numeric strings from being cast.
            $binder->setBooleanConversion(false);
            $binder->setFormulaConversion(false);
            Cell::setValueBinder($binder);
        }

        try {
            return $reader->load($file);
        } finally {
            Cell::setValueBinder($previousBinder);
        }
    }
}
