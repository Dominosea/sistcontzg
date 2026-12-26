<?php
declare(strict_types=1);

namespace Support;

use Domain\Exceptions\DomainException;
use ZipArchive;

final class SpreadsheetExport
{
    public static function formatDateEsVe(?string $isoDate): string
    {
        if ($isoDate === null || $isoDate === '') {
            return '';
        }
        $raw = substr($isoDate, 0, 10);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) !== 1) {
            return $raw;
        }
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }

    public static function formatAmountEsVe(string $amount, int $decimals = 2): string
    {
        $normalized = str_replace(',', '.', trim($amount));
        if ($normalized === '' || !preg_match('/^-?\d+(\.\d+)?$/', $normalized)) {
            return $amount;
        }
        $negative = str_starts_with($normalized, '-');
        $absolute = $negative ? substr($normalized, 1) : $normalized;
        $parts = explode('.', $absolute, 2);
        $integer = ltrim($parts[0], '0');
        if ($integer === '') {
            $integer = '0';
        }
        $fraction = substr(($parts[1] ?? '') . str_repeat('0', $decimals), 0, $decimals);
        $grouped = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integer) ?? $integer;
        return ($negative ? '-' : '') . $grouped . ',' . $fraction;
    }

    public static function csv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new DomainException('No se pudo preparar el CSV.');
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers, ';');
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $index => $_header) {
                $line[] = (string) ($row[$index] ?? '');
            }
            fputcsv($handle, $line, ';');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return $csv === false ? '' : $csv;
    }

    public static function xlsx(array $headers, array $rows): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new DomainException('No se pudo preparar el Excel.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            unlink($tmp);
            throw new DomainException('No se pudo crear el archivo Excel.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Hoja1" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>');

        $sheetRows = array_merge([$headers], $rows);
        $sheet = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($sheetRows as $rIndex => $cols) {
            $rowNum = $rIndex + 1;
            $sheet .= '<row r="' . $rowNum . '">';
            foreach (array_values($cols) as $cIndex => $value) {
                $col = self::columnLetter($cIndex);
                $ref = $col . $rowNum;
                $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t>'
                    . htmlspecialchars((string) $value, ENT_XML1)
                    . '</t></is></c>';
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $binary = (string) file_get_contents($tmp);
        unlink($tmp);
        return $binary;
    }

    private static function columnLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $n--;
            $letter = chr(65 + ($n % 26)) . $letter;
            $n = intdiv($n, 26);
        }
        return $letter;
    }
}
