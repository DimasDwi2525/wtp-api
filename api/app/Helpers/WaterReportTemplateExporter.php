<?php

namespace App\Helpers;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

class WaterReportTemplateExporter
{
    private const TEMPLATE = 'templates/water-report-template.xlsx';

    public static function monthly(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $end = $start->endOfMonth();
        $sheetNames = self::monthlySheetNames($start);
        $updates = self::monthlyUpdates($start, $end, $sheetNames);

        return self::build(
            'water-report-'.$month.'.xlsx',
            $updates,
            $sheetNames
        );
    }

    public static function daily(string $date): array
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $sheetName = $day->format('d.m.Y');
        $updates = self::dailyUpdates($day);

        return self::build(
            'water-report-'.$day->toDateString().'.xlsx',
            $updates,
            [$sheetName]
        );
    }

    private static function build(string $filename, array $updates, array $visibleSheetNames): array
    {
        $template = storage_path('app/'.self::TEMPLATE);

        if (! is_file($template)) {
            throw new RuntimeException('Water report template file is missing.');
        }

        $source = new ZipArchive();
        if ($source->open($template) !== true) {
            throw new RuntimeException('Failed to open water report template.');
        }

        $outputPath = storage_path('app/reports/'.$filename);
        if (! is_dir(dirname($outputPath))) {
            mkdir(dirname($outputPath), 0775, true);
        }

        $target = new ZipArchive();
        if ($target->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Failed to create water report export.');
        }

        $workbook = self::workbook($source);
        $orderedNames = array_values($visibleSheetNames);

        for ($i = 0; $i < $source->numFiles; $i++) {
            $name = $source->getNameIndex($i);

            if ($name === 'xl/calcChain.xml') {
                continue;
            }

            $content = $source->getFromIndex($i);

            if ($name === 'xl/workbook.xml') {
                $content = self::rewriteWorkbook($content, $workbook['sheets'], $orderedNames);
            } elseif ($name === 'xl/_rels/workbook.xml.rels') {
                $content = self::rewriteWorkbookRels($content);
            } elseif (isset($updates[$name])) {
                $content = self::rewriteWorksheet($content, $updates[$name]);
            }

            $target->addFromString($name, $content);
        }

        $target->close();
        $source->close();

        return ['path' => $outputPath, 'filename' => $filename];
    }

    private static function workbook(ZipArchive $zip): array
    {
        $workbook = new DOMDocument();
        $workbook->loadXML($zip->getFromName('xl/workbook.xml'));

        $rels = new DOMDocument();
        $rels->loadXML($zip->getFromName('xl/_rels/workbook.xml.rels'));

        $relMap = [];
        foreach ($rels->getElementsByTagName('Relationship') as $relationship) {
            $target = $relationship->getAttribute('Target');
            $relMap[$relationship->getAttribute('Id')] = str_starts_with($target, 'xl/')
                ? $target
                : 'xl/'.$target;
        }

        $sheets = [];
        foreach ($workbook->getElementsByTagName('sheet') as $sheet) {
            $rid = $sheet->getAttribute('r:id');
            $sheets[] = [
                'name' => $sheet->getAttribute('name'),
                'sheetId' => $sheet->getAttribute('sheetId'),
                'rid' => $rid,
                'path' => $relMap[$rid],
            ];
        }

        return ['sheets' => $sheets];
    }

    private static function rewriteWorkbook(string $xml, array $templateSheets, array $visibleSheetNames): string
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $document->formatOutput = false;
        $document->loadXML($xml);

        $sheetsNode = $document->getElementsByTagName('sheets')->item(0);
        while ($sheetsNode->firstChild) {
            $sheetsNode->removeChild($sheetsNode->firstChild);
        }

        foreach ($visibleSheetNames as $index => $name) {
            $template = self::templateSheetForName($templateSheets, $name);
            $sheet = $document->createElementNS('http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'sheet');
            $sheet->setAttribute('name', $name);
            $sheet->setAttribute('sheetId', (string) ($index + 1));
            $sheet->setAttribute('r:id', $template['rid']);
            $sheetsNode->appendChild($sheet);
        }

        return $document->saveXML();
    }

    private static function rewriteWorkbookRels(string $xml): string
    {
        $document = new DOMDocument();
        $document->loadXML($xml);

        foreach (iterator_to_array($document->getElementsByTagName('Relationship')) as $relationship) {
            if (str_contains($relationship->getAttribute('Type'), '/calcChain')) {
                $relationship->parentNode?->removeChild($relationship);
            }
        }

        return $document->saveXML();
    }

    private static function templateSheetForName(array $templateSheets, string $name): array
    {
        foreach ($templateSheets as $sheet) {
            if ($sheet['name'] === $name) {
                return $sheet;
            }
        }

        if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $name) === 1) {
            $day = (int) substr($name, 0, 2);
            foreach ($templateSheets as $sheet) {
                if (preg_match('/^'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'[.,]05[.,]2026$/', $sheet['name']) === 1) {
                    return $sheet;
                }
            }
        }

        return $templateSheets[0];
    }

    private static function rewriteWorksheet(string $xml, array $updates): string
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $document->formatOutput = false;
        $document->loadXML($xml);

        foreach ($updates as $cell => $value) {
            self::setCellValue($document, $cell, $value);
        }

        return $document->saveXML();
    }

    private static function setCellValue(DOMDocument $document, string $cell, mixed $value): void
    {
        $cellNode = self::cellNode($document, $cell);

        foreach (iterator_to_array($cellNode->childNodes) as $child) {
            if (in_array($child->nodeName, ['v', 'is', 'f'], true)) {
                $cellNode->removeChild($child);
            }
        }

        if ($value === null || $value === '') {
            $cellNode->removeAttribute('t');
            return;
        }

        if (is_numeric($value)) {
            $cellNode->removeAttribute('t');
            $cellNode->appendChild($document->createElement('v', (string) (float) $value));
            return;
        }

        $cellNode->setAttribute('t', 'inlineStr');
        $inline = $document->createElement('is');
        $text = $document->createElement('t');
        $text->appendChild($document->createTextNode((string) $value));
        $inline->appendChild($text);
        $cellNode->appendChild($inline);
    }

    private static function cellNode(DOMDocument $document, string $cell): DOMElement
    {
        foreach ($document->getElementsByTagName('c') as $node) {
            if ($node->getAttribute('r') === $cell) {
                return $node;
            }
        }

        [$column, $row] = self::splitCell($cell);
        $sheetData = $document->getElementsByTagName('sheetData')->item(0);
        $rowNode = null;

        foreach ($document->getElementsByTagName('row') as $candidate) {
            if ($candidate->getAttribute('r') === (string) $row) {
                $rowNode = $candidate;
                break;
            }
        }

        if (! $rowNode) {
            $rowNode = $document->createElement('row');
            $rowNode->setAttribute('r', (string) $row);
            $sheetData->appendChild($rowNode);
        }

        $cellNode = $document->createElement('c');
        $cellNode->setAttribute('r', $column.$row);
        $rowNode->appendChild($cellNode);

        return $cellNode;
    }

    private static function splitCell(string $cell): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $cell, $matches);

        return [$matches[1], (int) $matches[2]];
    }

    private static function monthlySheetNames(CarbonImmutable $start): array
    {
        $names = ['Resume (quality)', 'Resume (quantity)'];
        for ($day = 1; $day <= $start->daysInMonth; $day++) {
            $names[] = $start->day($day)->format('d.m.Y');
        }
        $names[] = 'RUNING HOURS';
        $names[] = 'Running Hours';

        return $names;
    }

    private static function monthlyUpdates(CarbonImmutable $start, CarbonImmutable $end, array $sheetNames): array
    {
        $updates = [
            'xl/worksheets/sheet1.xml' => self::resumeQualityUpdates($start, $end),
            'xl/worksheets/sheet2.xml' => self::resumeQuantityUpdates($start, $end),
            'xl/worksheets/sheet33.xml' => self::runningHourSheetUpdates($start, $end),
            'xl/worksheets/sheet35.xml' => self::runningHourSheetUpdates($start, $end),
        ];

        for ($day = 1; $day <= $start->daysInMonth; $day++) {
            $templatePath = $day === 31
                ? 'xl/worksheets/sheet34.xml'
                : 'xl/worksheets/sheet'.($day + 2).'.xml';
            $updates[$templatePath] = self::dailySheetUpdates($start->day($day));
        }

        return $updates;
    }

    private static function dailyUpdates(CarbonImmutable $day): array
    {
        $templatePath = $day->day === 31
            ? 'xl/worksheets/sheet34.xml'
            : 'xl/worksheets/sheet'.($day->day + 2).'.xml';

        return [$templatePath => self::dailySheetUpdates($day)];
    }

    private static function dailySheetUpdates(CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $cells = ['X4' => $day->format('d.m.Y')];

        self::putWtpBlock($cells, $date, 'LOC001', 7, 'C');
        self::putWtpBlock($cells, $date, 'LOC004', 14, 'C');
        self::putWtpBlock($cells, $date, 'LOC007', 23, 'C');
        self::putWtpBlock($cells, $date, 'LOC008', 30, 'C');
        self::putWtpBlock($cells, $date, 'LOC009', 36, 'C');
        self::putWtpBlock($cells, $date, 'LOC010', 44, 'C');
        self::putWtpBlock($cells, $date, 'LOC011', 50, 'C');
        self::putWtpBlock($cells, $date, 'LOC012', 44, 'M');
        self::putWtpBlock($cells, $date, 'LOC013', 50, 'M');

        self::putRoPlant($cells, $date);
        self::putRoProcess($cells, $date);
        self::putWaterProduction($cells, $date);
        self::putChemical($cells, $date);
        self::putCondenser($cells, $date);
        self::putPressure($cells, $date);
        self::putRunningHours($cells, $date);
        self::putCoalSieve($cells, $date);

        return $cells;
    }

    private static function putWtpBlock(array &$cells, string $date, string $location, int $startRow, string $startColumn): void
    {
        $columns = self::columnsFrom($startColumn, 8);
        $shifts = ['Shift Pagi', 'Shift Siang', 'Shift Malam'];
        foreach ($shifts as $index => $shift) {
            $row = DB::table('log_sheet_wtp')->whereDate('log_date', $date)->where('lokasi', $location)->where('shift', $shift)->first();
            if (! $row) {
                continue;
            }
            foreach (['ph', 'cond', 'tds', 'p_alk', 'm_alk', 'th', 'sio2', 'po4'] as $offset => $field) {
                $cells[$columns[$offset].($startRow + $index)] = $row->{$field} ?? null;
            }
        }
    }

    private static function putRoPlant(array &$cells, string $date): void
    {
        foreach (['RO001' => 6, 'RO002' => 7, 'RO003' => 8, 'RO004' => 9] as $location => $rowNumber) {
            $row = DB::table('log_sheet_ro_plant')->whereDate('log_date', $date)->where('lokasi', $location)->first();
            self::putFields($cells, $row, $rowNumber, 'M', ['ph', 'cond', 'th', 'cah', 'mgh', 't_alk', 't_cl', 'iron', 'frc', 'turbidity']);
        }
    }

    private static function putRoProcess(array &$cells, string $date): void
    {
        foreach (['PROC01' => 12, 'PROC02' => 13, 'PROC03' => 14, 'PROC04' => 15, 'PROC05' => 16, 'PROC06' => 17] as $location => $rowNumber) {
            $row = DB::table('log_sheet_ro_process')->whereDate('log_date', $date)->where('lokasi', $location)->first();
            self::putFields($cells, $row, $rowNumber, 'M', ['ph', 'cond', 'th', 'cah', 'mgh', 't_alk', 'iron', 'sio2', 'frc', 'turbidity', 'temp', 'coc']);
        }
    }

    private static function putWaterProduction(array &$cells, string $date): void
    {
        $row = DB::table('log_sheet_water_production')->whereDate('log_date', $date)->first();
        if (! $row) {
            return;
        }

        foreach ([
            'R19' => 'dm_prod', 'R20' => 'dm_cons', 'M21' => 'dm_stock_mtr', 'O21' => 'dm_stock_m3_actual',
            'R21' => 'drain_to_deaerator', 'R22' => 'fresh_prod', 'R23' => 'fresh_cons',
            'P24' => 'fresh_stock_mtr', 'R24' => 'fresh_stock_m3', 'W19' => 'drain_tank_mtr',
            'Y19' => 'drain_tank_m3', 'W20' => 'deaerator_mm', 'Y20' => 'deaerator_m3',
            'Y21' => 'raw_cons_wtp', 'W22' => 'rw_storage_mtr', 'Y22' => 'rw_storage_m3',
            'W23' => 'aux_ct_basin_mtr', 'Y23' => 'aux_ct_basin_m3',
            'W24' => 'main_ct_basin_mtr', 'Y24' => 'main_ct_basin_m3',
        ] as $cell => $field) {
            $cells[$cell] = $row->{$field} ?? null;
        }
    }

    private static function putChemical(array &$cells, string $date): void
    {
        $row = DB::table('log_sheet_chemical_usage')->whereDate('log_date', $date)->first();
        if (! $row) {
            return;
        }

        foreach ([
            'L33' => 'pac', 'L34' => 'poly', 'L35' => 'bio_pre',
            'N33' => 'cl2_sgr', 'N34' => 'ro_ant', 'N35' => 'naoh', 'P33' => 'hcl',
            'P34' => 'tsp', 'P35' => 'o2_sgr', 'R33' => 'nh3', 'R34' => 'biocide',
            'K31' => 'bio_acw_kgs', 'L31' => 'tsp_acw_kgs', 'M31' => 'naoh_acw_kgs',
            'N31' => 'bio_mcw_kgs', 'O31' => 'ctscale_mcw_kgs', 'P31' => 'pac_wwtp_kgs',
            'Q31' => 'poly_wwtp_kgs', 'R31' => 'bio_wwtp_kgs',
        ] as $cell => $field) {
            $cells[$cell] = $row->{$field} ?? null;
        }
    }

    private static function putCondenser(array &$cells, string $date): void
    {
        $unitOne = DB::table('log_sheet_condenser')->whereDate('log_date', $date)->where('unit_name', 'UNIT -I')->first();
        $unitTwo = DB::table('log_sheet_condenser')->whereDate('log_date', $date)->where('unit_name', 'UNIT -II')->first();
        self::putFields($cells, $unitOne, 31, 'T', ['inlet_pres', 'outlet_pres', 'delta_p', 'inlet_temp', 'outlet_temp', 'delta_t', 'vacuum_pres']);
        self::putFields($cells, $unitTwo, 33, 'T', ['inlet_pres', 'outlet_pres', 'delta_p', 'inlet_temp', 'outlet_temp', 'delta_t', 'vacuum_pres']);
        self::putFields($cells, $unitTwo, 35, 'W', ['acw_in_temp', 'acw_out_temp', 'acw_range', 'acw_approach']);
    }

    private static function putPressure(array &$cells, string $date): void
    {
        foreach (['LOC014' => 41, 'LOC015' => 43, 'LOC016' => 45] as $location => $rowNumber) {
            $row = DB::table('log_sheet_swro_uf_pressure')->whereDate('log_date', $date)->where('location_code', $location)->first();
            self::putFields($cells, $row, $rowNumber, 'V', ['inlet_pres', 'outlet_pres', 'delta_p', 'prod_pres', 'prod_flow']);
        }
        foreach (['LOC017' => 48, 'LOC018' => 49] as $location => $rowNumber) {
            $row = DB::table('log_sheet_bwro_pressure')->whereDate('log_date', $date)->where('location_code', $location)->first();
            self::putFields($cells, $row, $rowNumber, 'V', ['inlet_pres_1', 'inlet_pres_2', 'outlet_pres', 'delta_p', 'prod_pres']);
        }
    }

    private static function putRunningHours(array &$cells, string $date): void
    {
        $pump = DB::table('log_sheet_ro_pump_running_hours')->whereDate('log_date', $date)->first();
        self::putFields($cells, $pump, 38, 'K', ['intake_val', 'mmf_bw', 'mmf_fp', 'dtr_dea', 'dtr_drain', 'swro1_hp1', 'swro2_hp2', 'acw_val', 'raw_tr', 'mcw_val']);

        $mb = DB::table('log_sheet_mb_running_data')->whereDate('log_date', $date)->first();
        self::putFields($cells, $mb, 38, 'U', ['mb_i', 'mb_ii', 'mb_i_obr_m3', 'mb_2_obr_m3', 'rg_std_mb', 'last_obr_m3']);
    }

    private static function putCoalSieve(array &$cells, string $date): void
    {
        $row = DB::table('log_sheet_coal_sieve')->whereDate('log_date', $date)->first();
        if (! $row) {
            return;
        }

        $cells['X27'] = $row->size_above_10mm ?? null;
        $cells['V28'] = $row->size_6mm_10mm ?? null;
        $cells['X28'] = $row->size_4mm_6mm ?? null;
        $cells['Z27'] = $row->size_below_4mm ?? null;
    }

    private static function resumeQuantityUpdates(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $cells = [];
        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $rowNumber = $date->day + 4;
            $cells['A'.$rowNumber] = $date->day;

            $water = DB::table('log_sheet_water_production')->whereDate('log_date', $date->toDateString())->first();
            foreach ([
                'B' => 'raw_cons_wtp', 'C' => 'rw_storage_m3', 'D' => 'drain_tank_m3',
                'E' => 'aux_ct_basin_m3', 'F' => 'main_ct_basin_m3', 'G' => 'dm_prod',
                'H' => 'dm_cons', 'I' => 'dm_stock_m3_actual', 'J' => 'fresh_prod',
                'K' => 'fresh_cons', 'L' => 'fresh_stock_m3',
            ] as $column => $field) {
                $cells[$column.$rowNumber] = $water->{$field} ?? null;
            }

            $chem = DB::table('log_sheet_chemical_usage')->whereDate('log_date', $date->toDateString())->first();
            foreach ([
                'U' => 'pac', 'V' => 'poly', 'W' => 'bio_pre', 'X' => 'bio_ro',
                'Y' => 'cl2_sgr', 'Z' => 'ro_ant', 'AA' => 'naoh', 'AB' => 'hcl',
                'AC' => 'tsp', 'AD' => 'o2_sgr', 'AE' => 'nh3', 'AF' => 'biocide',
                'AG' => 'bio_acw_kgs', 'AH' => 'tsp_acw_kgs', 'AI' => 'naoh_acw_kgs',
                'AJ' => 'bio_mcw_kgs', 'AK' => 'ctscale_mcw_kgs',
                'AN' => 'bio_wwtp_kgs',
            ] as $column => $field) {
                $cells[$column.$rowNumber] = $chem->{$field} ?? null;
            }
        }

        return $cells;
    }

    private static function resumeQualityUpdates(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $cells = [];
        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $rowNumber = $date->day + 6;
            $cells['A'.$rowNumber] = $date->day;
            self::putAverageWtpToCells($cells, $date->toDateString(), 'LOC001', $rowNumber, 'N');
            self::putAverageWtpToCells($cells, $date->toDateString(), 'LOC004', $rowNumber, 'V');
        }

        return $cells;
    }

    private static function runningHourSheetUpdates(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $cells = [];
        for ($date = $start; $date->lessThanOrEqualTo($end); $date = $date->addDay()) {
            $rowNumber = $date->day + 2;
            $cells['A'.$rowNumber] = self::excelSerialDate($date);
            $pump = DB::table('log_sheet_ro_pump_running_hours')->whereDate('log_date', $date->toDateString())->first();
            self::putFields($cells, $pump, $rowNumber, 'B', ['intake_val', 'mmf_bw', 'mmf_fp', 'dtr_dea', 'dtr_drain', 'swro1_hp1', 'swro2_hp2', 'acw_val', 'raw_tr', 'mcw_val']);
            $mb = DB::table('log_sheet_mb_running_data')->whereDate('log_date', $date->toDateString())->first();
            self::putFields($cells, $mb, $rowNumber, 'L', ['mb_i', 'mb_ii', 'mb_i_obr_m3', 'mb_2_obr_m3', 'rg_std_mb', 'last_obr_m3']);
        }

        return $cells;
    }

    private static function putAverageWtpToCells(array &$cells, string $date, string $location, int $rowNumber, string $startColumn): void
    {
        $rows = DB::table('log_sheet_wtp')->whereDate('log_date', $date)->where('lokasi', $location)->get();
        $columns = self::columnsFrom($startColumn, 7);
        foreach (['ph', 'cond', 'tds', 'p_alk', 'm_alk', 'th', 'sio2'] as $offset => $field) {
            $values = $rows->pluck($field)->filter(fn ($value) => $value !== null && $value !== '');
            $cells[$columns[$offset].$rowNumber] = $values->isEmpty() ? null : round((float) $values->avg(), 3);
        }
    }

    private static function putFields(array &$cells, ?object $row, int $rowNumber, string $startColumn, array $fields): void
    {
        if (! $row) {
            return;
        }

        $columns = self::columnsFrom($startColumn, count($fields));
        foreach ($fields as $index => $field) {
            $cells[$columns[$index].$rowNumber] = $row->{$field} ?? null;
        }
    }

    private static function columnsFrom(string $startColumn, int $count): array
    {
        $number = self::columnNumber($startColumn);
        $columns = [];

        for ($i = 0; $i < $count; $i++) {
            $columns[] = self::columnName($number + $i);
        }

        return $columns;
    }

    private static function columnNumber(string $column): int
    {
        $number = 0;
        foreach (str_split($column) as $letter) {
            $number = ($number * 26) + ord($letter) - 64;
        }

        return $number;
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)).$name;
            $number = intdiv($number, 26);
        }

        return $name;
    }

    private static function excelSerialDate(CarbonImmutable $date): int
    {
        return $date->diffInDays(CarbonImmutable::create(1899, 12, 30));
    }
}
