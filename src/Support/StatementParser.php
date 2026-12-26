<?php
declare(strict_types=1);

namespace Support;

use Domain\Exceptions\DomainException;
use Domain\Money;
use ZipArchive;

final class StatementParser
{
    public static function parse(string $format, string $content): array
    {
        $format = strtoupper($format);
        if ($format === 'CSV') {
            return self::parseCsv($content);
        }
        if ($format === 'XLSX') {
            return self::parseXlsx($content);
        }
        throw new DomainException('El formato de extracto debe ser CSV o XLSX.');
    }

    public static function parseCsv(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $lines = preg_split("/\r\n|\n|\r/", trim($content)) ?: [];
        if ($lines === [] || $lines[0] === '') {
            throw new DomainException('El CSV del extracto está vacío.');
        }
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $header = str_getcsv(array_shift($lines), $delimiter);
        $map = self::headerMap($header);
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cols = str_getcsv($line, $delimiter);
            $rows[] = self::normalizeRow($cols, $map);
        }
        if ($rows === []) {
            throw new DomainException('El CSV no contiene movimientos.');
        }
        return $rows;
    }

    public static function parseXlsx(string $binary): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new DomainException('No se pudo preparar el archivo Excel.');
        }
        file_put_contents($tmp, $binary);
        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            unlink($tmp);
            throw new DomainException('El archivo Excel no es un XLSX válido.');
        }
        $shared = self::readSharedStrings($zip);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmp);
        if ($sheet === false) {
            throw new DomainException('El Excel no contiene la hoja 1.');
        }
        $xml = simplexml_load_string($sheet);
        if ($xml === false) {
            throw new DomainException('No se pudo leer la hoja del Excel.');
        }
        $xml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $grid = [];
        foreach ($xml->sheetData->row as $row) {
            $rowIndex = (int) $row['r'];
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $col = self::columnIndex($ref);
                $grid[$rowIndex][$col] = self::cellValue($cell, $shared);
            }
        }
        if ($grid === []) {
            throw new DomainException('El Excel del extracto está vacío.');
        }
        ksort($grid);
        $headerRow = array_shift($grid);
        ksort($headerRow);
        $header = [];
        $maxCol = $headerRow === [] ? 0 : max(array_keys($headerRow));
        for ($i = 0; $i <= $maxCol; $i++) {
            $header[] = (string) ($headerRow[$i] ?? '');
        }
        $map = self::headerMap($header);
        $rows = [];
        foreach ($grid as $colsByIndex) {
            $cols = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $cols[] = (string) ($colsByIndex[$i] ?? '');
            }
            if (implode('', $cols) === '') {
                continue;
            }
            $rows[] = self::normalizeRow($cols, $map);
        }
        if ($rows === []) {
            throw new DomainException('El Excel no contiene movimientos.');
        }
        return $rows;
    }

    private static function headerMap(array $header): array
    {
        $normalized = [];
        foreach ($header as $index => $name) {
            $key = strtolower(trim((string) $name));
            $key = strtr($key, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
            $normalized[$key] = $index;
        }
        $date = $normalized['fecha'] ?? $normalized['date'] ?? $normalized['statement_date'] ?? null;
        $description = $normalized['descripcion'] ?? $normalized['description'] ?? $normalized['concepto'] ?? null;
        $amount = $normalized['monto'] ?? $normalized['amount'] ?? $normalized['amount_orig'] ?? null;
        $reference = $normalized['referencia'] ?? $normalized['reference'] ?? null;
        if ($date === null || $description === null || $amount === null) {
            throw new DomainException('El extracto requiere columnas fecha, descripcion y monto.');
        }
        return [
            'date' => $date,
            'description' => $description,
            'amount' => $amount,
            'reference' => $reference,
        ];
    }

    private static function normalizeRow(array $cols, array $map): array
    {
        $dateRaw = trim((string) ($cols[$map['date']] ?? ''));
        $description = trim((string) ($cols[$map['description']] ?? ''));
        $amountRaw = trim((string) ($cols[$map['amount']] ?? ''));
        $reference = $map['reference'] === null ? null : trim((string) ($cols[$map['reference']] ?? ''));
        if ($description === '' || $amountRaw === '') {
            throw new DomainException('Cada movimiento requiere descripcion y monto.');
        }
        $amountRaw = str_replace([' ', ','], ['', '.'], $amountRaw);
        $amount = Money::amount($amountRaw);
        if (Money::isZero($amount)) {
            throw new DomainException('El monto del extracto no puede ser cero.');
        }
        return [
            'statement_date' => self::normalizeDate($dateRaw),
            'description' => $description,
            'amount_orig' => $amount,
            'reference' => $reference === '' ? null : $reference,
        ];
    }

    private static function normalizeDate(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $m) === 1) {
            return $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        throw new DomainException('Fecha de extracto inválida: ' . $value);
    }

    private static function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $doc = simplexml_load_string($xml);
        if ($doc === false) {
            return [];
        }
        $strings = [];
        foreach ($doc->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
                continue;
            }
            $text = '';
            foreach ($si->r as $run) {
                $text .= (string) $run->t;
            }
            $strings[] = $text;
        }
        return $strings;
    }

    private static function cellValue(\SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell['t'];
        $value = isset($cell->v) ? (string) $cell->v : '';
        if ($type === 's') {
            return (string) ($shared[(int) $value] ?? '');
        }
        if ($type === 'inlineStr') {
            return (string) ($cell->is->t ?? '');
        }
        return $value;
    }

    private static function columnIndex(string $cellRef): int
    {
        preg_match('/^[A-Z]+/', strtoupper($cellRef), $m);
        $letters = $m[0] ?? 'A';
        $index = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }
        return $index - 1;
    }
}
