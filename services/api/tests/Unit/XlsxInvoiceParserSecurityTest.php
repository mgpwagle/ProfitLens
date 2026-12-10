<?php

namespace Tests\Unit;

use App\Services\CsvInvoiceParser;
use App\Services\XlsxInvoiceParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

class XlsxInvoiceParserSecurityTest extends TestCase
{
    public function test_rejects_highly_compressed_archive_entries(): void
    {
        $contents = $this->archive([
            'xl/worksheets/sheet1.xml' => str_repeat('A', 2 * 1024 * 1024),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('highly-compressed');
        (new XlsxInvoiceParser(new CsvInvoiceParser()))->extract($contents);
    }

    public function test_rejects_xml_document_type_and_entity_declarations(): void
    {
        $contents = $this->archive([
            'xl/workbook.xml' => '<?xml version="1.0"?><!DOCTYPE workbook [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><workbook><sheets><sheet name="Invoice" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0"?><worksheet><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>Invoice</t></is></c></row></sheetData></worksheet>',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('document types and entities');
        (new XlsxInvoiceParser(new CsvInvoiceParser()))->extract($contents);
    }

    public function test_rejects_external_worksheet_relationships(): void
    {
        $contents = $this->archive([
            'xl/workbook.xml' => '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Invoice" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="https://example.invalid/sheet.xml" TargetMode="External"/></Relationships>',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('safe internal worksheet');
        (new XlsxInvoiceParser(new CsvInvoiceParser()))->extract($contents);
    }

    /** @param array<string, string> $entries */
    private function archive(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'profitlens-xlsx-security-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($entries as $name => $contents) {
            self::assertTrue($zip->addFromString($name, $contents));
        }
        self::assertTrue($zip->close());
        $contents = file_get_contents($path);
        @unlink($path);
        self::assertIsString($contents);

        return $contents;
    }
}
