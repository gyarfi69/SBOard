<?php

namespace App\Services;

use SimpleXMLElement;
use UnexpectedValueException;
use ZipArchive;

class XlsxSheetReader
{
    private const MAX_XML_BYTES = 8 * 1024 * 1024;

    public function read(string $path, string $sheetName): array
    {
        if (! class_exists(ZipArchive::class) || ! function_exists('simplexml_load_string')) {
            throw new UnexpectedValueException('Az XLSX előnézethez a kiszolgálón ZIP és SimpleXML PHP-bővítmény szükséges.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnexpectedValueException('A fájl nem olvasható XLSX munkafüzetként.');
        }
        try {
            $workbook = $this->xml($zip, 'xl/workbook.xml');
            $relations = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
            $id = null;
            foreach ($workbook->sheets->sheet as $sheet) {
                if (mb_strtolower(trim((string) $sheet['name'])) === mb_strtolower($sheetName)) {
                    $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                    break;
                }
            }

            $sheetTarget = null;
            $stringsTarget = null;
            foreach ($relations as $relation) {
                if (strcasecmp((string) $relation['TargetMode'], 'External') === 0) {
                    continue;
                }
                $target = (string) $relation['Target'];
                $target = str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target;
                $type = (string) $relation['Type'];
                if ((string) $relation['Id'] === $id && str_ends_with($type, '/worksheet')
                    && preg_match('~^xl/worksheets/[a-zA-Z0-9_.-]+[.]xml$~D', $target)) {
                    $sheetTarget = $target;
                }
                if (str_ends_with($type, '/sharedStrings') && $target === 'xl/sharedStrings.xml') {
                    $stringsTarget = $target;
                }
            }
            if ($sheetTarget === null) {
                throw new UnexpectedValueException('A munkafüzetben nem található a kiválasztott lap: '.$sheetName.'.');
            }
            $strings = [];
            if ($stringsTarget !== null) {
                foreach ($this->xml($zip, $stringsTarget)->si as $item) {
                    $strings[] = $this->text($item);
                }
            }

            $cells = [];
            foreach ($this->xml($zip, $sheetTarget)->sheetData->row as $row) {
                foreach ($row->c as $cell) {
                    $address = (string) $cell['r'];
                    if (! preg_match('/^[A-V](?:[1-9]|[1-9][0-9]|1[0-9]{2}|200)$/D', $address)) {
                        continue;
                    }
                    $value = match ((string) $cell['t']) {
                        's' => $strings[(int) $cell->v] ?? '',
                        'inlineStr' => $this->text($cell->is),
                        default => (string) $cell->v,
                    };
                    if (isset($cell->f) || (string) $cell['t'] === 'e') {
                        $cells[$address] = ['value' => '', 'unsupported' => true];
                    } elseif (trim($value) !== '') {
                        $cells[$address] = ['value' => trim($value), 'unsupported' => false];
                    }
                }
            }
            return $cells;
        } finally {
            $zip->close();
        }
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $entry = $zip->statName($name);
        if (! $entry || $entry['size'] > self::MAX_XML_BYTES) {
            throw new UnexpectedValueException('Az XLSX egyik szükséges része hiányzik vagy túl nagy.');
        }
        $text = $zip->getFromName($name);
        if ($text === false || str_contains($text, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $text)) {
            throw new UnexpectedValueException('Az XLSX XML-tartalma nem feldolgozható.');
        }
        $xml = simplexml_load_string($text, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($xml === false) {
            throw new UnexpectedValueException('Az XLSX XML-tartalma nem feldolgozható.');
        }
        return $xml;
    }

    private function text(SimpleXMLElement $item): string
    {
        $text = (string) $item->t;
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }
        return $text;
    }
}
