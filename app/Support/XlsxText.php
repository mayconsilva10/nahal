<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Lê a primeira aba de uma planilha do Excel (.xlsx) como texto: uma linha por linha da planilha, com as células
 * separadas por tabulação. Lê só os valores (sem fórmulas nem formatação) e sem bibliotecas externas.
 */
class XlsxText
{
    /**
     * Tamanho máximo (descompactado) de cada parte lida da planilha, contra arquivos "bomba".
     */
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    private const MAX_ROWS = 1000;

    private const MAIN_NAMESPACE = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @throws RuntimeException quando o arquivo não é uma planilha .xlsx válida
     */
    public static function read(string $path, int $limit = 15000): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('O arquivo não é uma planilha .xlsx.');
        }

        try {
            $sheet = self::firstSheetPath($zip);
            $strings = self::sharedStrings($zip);

            return self::rows(self::part($zip, $sheet) ?? throw new RuntimeException('A planilha não tem abas.'), $strings, $limit);
        } finally {
            $zip->close();
        }
    }

    /**
     * Caminho da primeira aba, conforme a ordem do workbook.
     */
    private static function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = self::part($zip, 'xl/workbook.xml');
        $relations = self::part($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbook === null || $relations === null) {
            return 'xl/worksheets/sheet1.xml';
        }

        $relationId = null;
        $reader = self::reader($workbook);

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'sheet') {
                $relationId = $reader->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                break;
            }
        }

        $reader = self::reader($relations);

        while ($relationId !== null && $reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'Relationship' && $reader->getAttribute('Id') === $relationId) {
                $target = ltrim((string) $reader->getAttribute('Target'), '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * Textos compartilhados da planilha (as células de texto guardam só o índice).
     *
     * @return list<string>
     */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::part($zip, 'xl/sharedStrings.xml');

        if ($xml === null) {
            return [];
        }

        $strings = [];
        $reader = self::reader($xml);

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $strings[] = self::textOf($reader);
            }
        }

        return $strings;
    }

    /**
     * @param  list<string>  $strings
     */
    private static function rows(string $xml, array $strings, int $limit): string
    {
        $lines = [];
        $length = 0;
        $reader = self::reader($xml);

        while ($reader->read() && count($lines) < self::MAX_ROWS && $length < $limit) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }

            $row = new \DOMDocument;
            $row->appendChild($row->importNode($reader->expand() ?: throw new RuntimeException('Planilha inválida.'), true));
            $cells = [];

            foreach ($row->getElementsByTagNameNS(self::MAIN_NAMESPACE, 'c') as $cell) {
                $column = self::columnIndex($cell->getAttribute('r')) ?? count($cells);
                $cells[$column] = self::cellValue($cell, $strings);
            }

            if (array_filter($cells, fn (string $value): bool => $value !== '') === []) {
                continue;
            }

            $line = implode("\t", array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells));
            $lines[] = rtrim($line, "\t");
            $length += mb_strlen($line) + 1;
        }

        return mb_substr(implode("\n", $lines), 0, $limit);
    }

    /**
     * @param  list<string>  $strings
     */
    private static function cellValue(\DOMElement $cell, array $strings): string
    {
        $type = $cell->getAttribute('t');

        if ($type === 'inlineStr') {
            return self::clean($cell->textContent);
        }

        $value = '';

        foreach ($cell->getElementsByTagNameNS(self::MAIN_NAMESPACE, 'v') as $node) {
            $value = $node->textContent;
        }

        return match ($type) {
            's' => self::clean($strings[(int) $value] ?? ''),
            'b' => $value === '1' ? 'Sim' : 'Não',
            'str', 'e' => self::clean($value),
            default => is_numeric($value) ? self::number((float) $value) : self::clean($value),
        };
    }

    /**
     * Número sem ruído de ponto flutuante: 35.499999999 vira "35.5".
     */
    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format(round($value, 6), 6, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /**
     * "B12" vira 1 (coluna B, contando do zero).
     */
    private static function columnIndex(string $reference): ?int
    {
        if (! preg_match('/^([A-Z]+)\d*$/', strtoupper($reference), $match)) {
            return null;
        }

        $index = 0;

        foreach (str_split($match[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /**
     * Texto de um elemento com várias partes (texto com formatação mista), ignorando a pronúncia (rPh).
     */
    private static function textOf(XMLReader $reader): string
    {
        $node = $reader->expand();

        if (! $node instanceof \DOMElement) {
            return '';
        }

        foreach (iterator_to_array($node->getElementsByTagNameNS(self::MAIN_NAMESPACE, 'rPh')) as $phonetic) {
            $phonetic->parentNode?->removeChild($phonetic);
        }

        return self::clean($node->textContent);
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/[\t\r\n]+/', ' ', $value));
    }

    private static function part(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new RuntimeException('A planilha é grande demais.');
        }

        $content = $zip->getFromName($name);

        return $content === false ? null : $content;
    }

    private static function reader(string $xml): XMLReader
    {
        $reader = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);

        if (! $reader instanceof XMLReader) {
            throw new RuntimeException('Planilha inválida.');
        }

        return $reader;
    }
}
