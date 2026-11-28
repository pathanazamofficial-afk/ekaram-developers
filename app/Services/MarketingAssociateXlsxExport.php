<?php
declare(strict_types=1);

final class MarketingAssociateXlsxExport
{
    private const HEADINGS = [
        'Serial Number',
        'Associate Name',
        'Employee ID',
        'Login ID',
        'Mobile Number',
        'Email Address',
        'Designation',
        'Reporting Manager',
        'Account Status',
        'Date of Joining',
        'Account Created Date',
        'Last Login Date',
        'Last Password Reset Date',
    ];

    private const COLUMN_WIDTHS = [13, 30, 18, 18, 19, 32, 30, 30, 18, 19, 22, 22, 26];

    public static function build(array $associates): string
    {
        $path = tempnam(sys_get_temp_dir(), 'associate-export-');
        if ($path === false) {
            throw new RuntimeException('Unable to allocate a temporary XLSX file.');
        }

        try {
            $entries = [
                '[Content_Types].xml' => self::contentTypes(),
                '_rels/.rels' => self::rootRelationships(),
                'xl/workbook.xml' => self::workbook(),
                'xl/_rels/workbook.xml.rels' => self::workbookRelationships(),
                'xl/styles.xml' => self::styles(),
                'xl/worksheets/sheet1.xml' => self::worksheet($associates),
            ];
            if (class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('Unable to create the XLSX archive.');
                }
                foreach ($entries as $name => $contents) {
                    if (!$zip->addFromString($name, $contents)) {
                        throw new RuntimeException('Unable to add a worksheet component to the XLSX archive.');
                    }
                }
                if (!$zip->close()) {
                    throw new RuntimeException('Unable to finish the XLSX archive.');
                }
            } else {
                self::writeZipArchive($path, $entries);
            }
        } catch (Throwable $exception) {
            @unlink($path);
            throw $exception;
        }

        return $path;
    }

    private static function writeZipArchive(string $path, array $entries): void
    {
        if (!function_exists('gzdeflate')) {
            throw new RuntimeException('The PHP zlib extension is required to export XLSX files.');
        }

        $localRecords = '';
        $centralDirectory = '';
        $offset = 0;
        $entryCount = 0;
        foreach ($entries as $name => $contents) {
            $nameLength = strlen($name);
            $uncompressedSize = strlen($contents);
            $compressed = gzdeflate($contents, 6);
            if ($compressed === false) {
                throw new RuntimeException('Unable to compress an XLSX component.');
            }
            $compressedSize = strlen($compressed);
            $checksum = crc32($contents);
            $localRecords .= pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0,
                8,
                0,
                33,
                $checksum,
                $compressedSize,
                $uncompressedSize,
                $nameLength,
                0
            ) . $name . $compressed;
            $centralDirectory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                8,
                0,
                33,
                $checksum,
                $compressedSize,
                $uncompressedSize,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;
            $offset = strlen($localRecords);
            $entryCount++;
        }

        $directoryOffset = strlen($localRecords);
        $archive = $localRecords . $centralDirectory . pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            $entryCount,
            $entryCount,
            strlen($centralDirectory),
            $directoryOffset,
            0
        );
        if (file_put_contents($path, $archive, LOCK_EX) !== strlen($archive)) {
            throw new RuntimeException('Unable to write the XLSX archive.');
        }
    }

    private static function worksheet(array $associates): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" '
            . 'activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        foreach (self::COLUMN_WIDTHS as $index => $width) {
            $column = $index + 1;
            $xml .= '<col min="' . $column . '" max="' . $column . '" width="' . $width . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData><row r="1">';
        foreach (self::HEADINGS as $index => $heading) {
            $xml .= self::stringCell(self::columnName($index + 1) . '1', $heading, 1);
        }
        $xml .= '</row>';

        $dateKeys = [9 => 'joined_at', 10 => 'account_created_at', 11 => 'last_login_at', 12 => 'last_password_reset_at'];
        foreach ($associates as $index => $associate) {
            $rowNumber = $index + 2;
            $designation = is_string($associate['designation_code'] ?? null)
                ? (MarketingAssociateHierarchy::DESIGNATIONS[$associate['designation_code']] ?? '')
                : '';
            $values = [
                $index + 1,
                (string) ($associate['full_name'] ?? ''),
                (string) ($associate['employee_id'] ?? ''),
                (string) ($associate['login_id'] ?? ''),
                (string) ($associate['phone'] ?? ''),
                (string) ($associate['email'] ?? ''),
                $designation,
                (string) ($associate['manager_name'] ?? ''),
                self::accountStatus($associate),
                (string) ($associate['joined_at'] ?? $associate['account_created_at'] ?? ''),
                (string) ($associate['account_created_at'] ?? ''),
                (string) ($associate['last_login_at'] ?? ''),
                (string) ($associate['last_password_reset_at'] ?? ''),
            ];
            $xml .= '<row r="' . $rowNumber . '">';
            foreach ($values as $columnIndex => $value) {
                $reference = self::columnName($columnIndex + 1) . $rowNumber;
                if ($columnIndex === 0) {
                    $xml .= '<c r="' . $reference . '" t="n"><v>' . (int) $value . '</v></c>';
                } elseif (isset($dateKeys[$columnIndex])) {
                    $xml .= self::dateCell($reference, $value);
                } else {
                    $xml .= self::stringCell($reference, (string) $value);
                }
            }
            $xml .= '</row>';
        }

        $lastRow = count($associates) + 1;
        return $xml . '</sheetData><autoFilter ref="A1:M' . $lastRow . '"/></worksheet>';
    }

    private static function accountStatus(array $associate): string
    {
        if (($associate['approval_status'] ?? '') === 'blocked' || ($associate['account_status'] ?? '') === 'blocked') {
            return 'Blocked';
        }
        if (($associate['approval_status'] ?? '') !== 'approved') {
            return ucfirst((string) ($associate['approval_status'] ?? 'pending'));
        }

        return ucfirst((string) ($associate['account_status'] ?? 'inactive'));
    }

    private static function stringCell(string $reference, string $value, int $style = 0): string
    {
        $styleAttribute = $style > 0 ? ' s="' . $style . '"' : '';
        return '<c r="' . $reference . '" t="inlineStr"' . $styleAttribute . '><is><t>'
            . htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8')
            . '</t></is></c>';
    }

    private static function dateCell(string $reference, string $value): string
    {
        if ($value === '') {
            return '<c r="' . $reference . '" t="inlineStr"><is><t></t></is></c>';
        }
        try {
            $date = new DateTimeImmutable(substr($value, 0, 10), new DateTimeZone('UTC'));
        } catch (Throwable $exception) {
            throw new RuntimeException('An associate export contains an invalid date.', 0, $exception);
        }
        $epoch = new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC'));
        $serial = $epoch->diff($date)->days;

        return '<c r="' . $reference . '" s="2" t="n"><v>' . $serial . '</v></c>';
    }

    private static function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder) . $name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Marketing Associates" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private static function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd mmm yyyy"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }
}
