<?php

namespace App\Services\Sheet;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * A small .xlsx reader (no package needed): sheet names and cell values of columns A–R. Values are the cached results of formulas.
 * Only the table area is of interest, so columns beyond R are never read (the client's workbook has loose notes far to the right and below).
 */
class XlsxReader
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @return array<string, array<int, array<string, string>>> sheet name => row number => column letter => text */
    public function read(string $path, string $lastColumn = 'R'): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This is not an Excel (.xlsx) file.');
        }

        try {
            $strings = $this->sharedStrings($zip);
            $workbook = $this->xml($zip, 'xl/workbook.xml');
            $rels = [];
            if ($relXml = $this->xml($zip, 'xl/_rels/workbook.xml.rels', false)) {
                foreach ($relXml->Relationship as $r) {
                    $rels[(string) $r['Id']] = ltrim((string) $r['Target'], '/');
                }
            }

            $out = [];
            $i = -1;
            foreach ($workbook->sheets->sheet as $sheet) {
                $i++;
                $rid = (string) $sheet->attributes(self::NS_REL)['id'];
                $target = $rels[$rid] ?? null;
                $file = $target ? (str_starts_with($target, 'xl/') ? $target : 'xl/' . $target) : 'xl/worksheets/sheet' . ((int) $i + 1) . '.xml';
                $out[(string) $sheet['name']] = $this->cells($this->xml($zip, $file), $strings, $lastColumn);
            }

            return $out;
        } finally {
            $zip->close();
        }
    }

    private function xml(ZipArchive $zip, string $name, bool $required = true): ?SimpleXMLElement
    {
        $raw = $zip->getFromName($name);
        if ($raw === false) {
            if ($required) {
                throw new RuntimeException("The workbook is missing {$name}.");
            }

            return null;
        }
        $x = simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NONET);
        if (!$x) {
            throw new RuntimeException("Could not read {$name}.");
        }

        return $x;
    }

    /** @return string[] */
    private function sharedStrings(ZipArchive $zip): array
    {
        $x = $this->xml($zip, 'xl/sharedStrings.xml', false);
        $out = [];
        if ($x) {
            foreach ($x->si as $si) {
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $out[] = $text;
            }
        }

        return $out;
    }

    private function cells(SimpleXMLElement $sheet, array $strings, string $lastColumn): array
    {
        $rows = [];
        $sheet->registerXPathNamespace('m', self::NS_MAIN);
        foreach ($sheet->xpath('//m:sheetData/m:row/m:c') ?: [] as $c) {
            if (!preg_match('/^([A-Z]+)(\d+)$/', (string) $c['r'], $m)) {
                continue;
            }
            [, $col, $row] = $m;
            if (strlen($col) > 1 || $col > $lastColumn) {
                continue;
            }
            $type = (string) $c['t'];
            if ($type === 'inlineStr') {
                $val = '';
                foreach ($c->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $val .= (string) $t;
                }
            } else {
                $v = isset($c->v) ? (string) $c->v : '';
                $val = $type === 's' ? ($strings[(int) $v] ?? '') : $v;
            }
            $val = trim($val);
            if ($val !== '') {
                $rows[(int) $row][$col] = $val;
            }
        }
        ksort($rows);

        return $rows;
    }
}
