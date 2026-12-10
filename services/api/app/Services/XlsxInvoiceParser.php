<?php

namespace App\Services;

use DateTimeImmutable;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class XlsxInvoiceParser
{
    public function __construct(private readonly CsvInvoiceParser $csvParser)
    {
    }

    /** @return array<string, mixed> */
    public function extract(string $contents): array
    {
        if ($contents === '' || strlen($contents) > 20 * 1024 * 1024 || ! class_exists(ZipArchive::class)) {
            throw new RuntimeException('XLSX parser is unavailable or the file exceeds the size limit.');
        }

        $temporary = tempnam(sys_get_temp_dir(), 'profitlens-xlsx-');
        if ($temporary === false) {
            throw new RuntimeException('XLSX parser could not allocate a temporary file.');
        }
        try {
            if (file_put_contents($temporary, $contents) === false) {
                throw new RuntimeException('XLSX source could not be staged for safe parsing.');
            }
            $zip = new ZipArchive();
            if ($zip->open($temporary, ZipArchive::RDONLY) !== true) {
                throw new RuntimeException('XLSX archive is malformed.');
            }
            try {
                if ($zip->numFiles < 1 || $zip->numFiles > 1000) {
                    throw new RuntimeException('XLSX archive contains an invalid number of entries.');
                }
                $uncompressed = 0;
                $entryNames = [];
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
                    $normalizedName = strtolower($name);
                    $entrySize = (int) ($stat['size'] ?? 0);
                    $compressedSize = (int) ($stat['comp_size'] ?? 0);
                    $uncompressed += $entrySize;

                    // Reject ambiguous archive paths and highly-compressed entries before
                    // reading XML into memory. The upload limit alone does not stop zip bombs.
                    if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') ||
                        isset($entryNames[$normalizedName]) ||
                        str_starts_with($normalizedName, 'xl/externallinks/') ||
                        str_starts_with($normalizedName, 'xl/embeddings/') ||
                        str_starts_with($normalizedName, 'xl/activex/') ||
                        str_ends_with($normalizedName, 'vbaproject.bin')) {
                        throw new RuntimeException('XLSX archive contains an unsupported or unsafe entry.');
                    }
                    $entryNames[$normalizedName] = true;
                    if ($entrySize > 20 * 1024 * 1024 ||
                        ($entrySize > 1024 * 1024 && ($compressedSize === 0 || $entrySize / $compressedSize > 200))) {
                        throw new RuntimeException('XLSX archive contains an oversized or highly-compressed entry.');
                    }
                    if ($uncompressed > 100 * 1024 * 1024) {
                        throw new RuntimeException('XLSX expanded content exceeds the safe parsing limit.');
                    }
                }

                $shared = $this->sharedStrings($zip);
                $dateStyles = $this->dateStyles($zip);
                $sheetPath = $this->firstSheetPath($zip);
                $sheetXml = $zip->getFromName($sheetPath);
                if (! is_string($sheetXml) || strlen($sheetXml) > 20 * 1024 * 1024) {
                    throw new RuntimeException('XLSX first worksheet is missing or too large.');
                }
                $sheet = $this->xml($sheetXml);
                $sheet->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $rows = $sheet->xpath('//m:sheetData/m:row');
                if (! is_array($rows) || $rows === [] || count($rows) > 501) {
                    throw new RuntimeException('XLSX worksheet must contain a header and no more than 500 data rows.');
                }

                $csv = fopen('php://temp', 'r+');
                if (! is_resource($csv)) {
                    throw new RuntimeException('XLSX parser could not allocate a conversion stream.');
                }
                try {
                    foreach ($rows as $row) {
                        $values = [];
                        foreach ($row->c as $cell) {
                            if (isset($cell->f)) {
                                throw new RuntimeException('XLSX formulas are not evaluated. Replace formula cells with verified values before upload.');
                            }
                            $reference = (string) $cell['r'];
                            $column = $this->columnIndex($reference);
                            $type = (string) $cell['t'];
                            $style = (int) ($cell['s'] ?? 0);
                            $value = (string) ($cell->v ?? '');
                            if ($type === 's') {
                                $value = $shared[(int) $value] ?? '';
                            } elseif ($type === 'inlineStr') {
                                $value = $this->inlineString($cell);
                            } elseif ($type === 'b') {
                                throw new RuntimeException('Boolean cells are not supported in invoice tables.');
                            } elseif ($type === 'e') {
                                throw new RuntimeException('XLSX worksheet contains an Excel error cell.');
                            } elseif (isset($dateStyles[$style]) && is_numeric($value)) {
                                $days = (int) floor((float) $value);
                                $value = (new DateTimeImmutable('1899-12-30'))->modify('+'.$days.' days')->format('Y-m-d');
                            }
                            $values[$column] = $value;
                        }
                        if ($values === []) {
                            fputcsv($csv, [], ',', '"', '');
                            continue;
                        }
                        $max = max(array_keys($values));
                        if ($max > 99) {
                            throw new RuntimeException('XLSX worksheet contains more than 100 columns.');
                        }
                        $ordered = [];
                        for ($i = 0; $i <= $max; $i++) {
                            $ordered[] = $values[$i] ?? '';
                        }
                        fputcsv($csv, $ordered, ',', '"', '');
                    }
                    rewind($csv);
                    $csvContents = stream_get_contents($csv);
                } finally {
                    fclose($csv);
                }
                if (! is_string($csvContents)) {
                    throw new RuntimeException('XLSX worksheet could not be converted safely.');
                }

                return $this->csvParser->extract($csvContents);
            } finally {
                $zip->close();
            }
        } finally {
            @unlink($temporary);
        }
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        $contents = $zip->getFromName('xl/sharedStrings.xml');
        if (! is_string($contents)) {
            return [];
        }
        if (strlen($contents) > 10 * 1024 * 1024) {
            throw new RuntimeException('XLSX shared-string table is too large.');
        }
        $xml = $this->xml($contents);
        $xml->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $items = $xml->xpath('//m:si');
        $strings = [];
        foreach ($items ?: [] as $item) {
            $text = '';
            foreach ($item->xpath('.//*[local-name()="t"]') ?: [] as $part) {
                $text .= (string) $part;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /** @return array<int, true> */
    private function dateStyles(ZipArchive $zip): array
    {
        $contents = $zip->getFromName('xl/styles.xml');
        if (! is_string($contents)) {
            return [];
        }
        $xml = $this->xml($contents);
        $custom = [];
        foreach ($xml->xpath('//*[local-name()="numFmt"]') ?: [] as $format) {
            $custom[(int) $format['numFmtId']] = (string) $format['formatCode'];
        }
        $dateFormats = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];
        $styles = [];
        foreach ($xml->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [] as $index => $xf) {
            $formatId = (int) $xf['numFmtId'];
            $formatCode = strtolower($custom[$formatId] ?? '');
            if (in_array($formatId, $dateFormats, true) || ($formatCode !== '' && preg_match('/[ymd]/', $formatCode))) {
                $styles[(int) $index] = true;
            }
        }

        return $styles;
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbookContents = $zip->getFromName('xl/workbook.xml');
        $relationshipsContents = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbookContents) || ! is_string($relationshipsContents)) {
            throw new RuntimeException('XLSX workbook metadata is missing.');
        }
        $workbook = $this->xml($workbookContents);
        $sheets = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]');
        if (! is_array($sheets) || ! isset($sheets[0])) {
            throw new RuntimeException('XLSX workbook has no worksheet.');
        }
        $relationshipId = (string) $sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $relationships = $this->xml($relationshipsContents);
        foreach ($relationships->xpath('//*[local-name()="Relationship"]') ?: [] as $relationship) {
            if ((string) $relationship['Id'] === $relationshipId) {
                if (strtolower((string) $relationship['TargetMode']) === 'external' ||
                    ! str_ends_with(strtolower((string) $relationship['Type']), '/worksheet')) {
                    throw new RuntimeException('XLSX first worksheet relationship is not a safe internal worksheet.');
                }
                $target = ltrim((string) $relationship['Target'], '/');
                if ($target === '' || str_contains($target, '..') || str_contains($target, '\\\\') ||
                    str_contains($target, '?') || str_contains($target, '#')) {
                    throw new RuntimeException('XLSX worksheet relationship is unsafe.');
                }

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        throw new RuntimeException('XLSX first worksheet relationship could not be resolved.');
    }

    private function inlineString(SimpleXMLElement $cell): string
    {
        $text = '';
        foreach ($cell->is->xpath('.//*[local-name()="t"]') ?: [] as $part) {
            $text .= (string) $part;
        }

        return $text;
    }

    private function columnIndex(string $reference): int
    {
        if (! preg_match('/^([A-Z]+)/i', $reference, $match)) {
            throw new RuntimeException('XLSX cell reference is invalid.');
        }
        $index = 0;
        foreach (str_split(strtoupper($match[1])) as $letter) {
            $index = ($index * 26) + ord($letter) - 64;
        }

        return $index - 1;
    }

    private function xml(string $contents): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            if (preg_match('/<!\\s*(?:DOCTYPE|ENTITY)\\b/i', $contents)) {
                throw new RuntimeException('XLSX XML document types and entities are not supported.');
            }
            $xml = simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOCDATA);
            if (! $xml instanceof SimpleXMLElement) {
                throw new RuntimeException('XLSX contains malformed XML.');
            }

            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
