<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class CustomerImportService
{
    /**
     * Importer des clients depuis un fichier Excel (.xlsx) ou CSV.
     *
     * @return array{
     *     imported_count: int,
     *     updated_count: int,
     *     skipped_count: int,
     *     total_rows: int,
     *     errors: array<int, array{row: int, message: string}>
     * }
     *
     * @throws ValidationException
     */
    public function import(UploadedFile $file, int $tenantId, string $onDuplicate = 'skip'): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');
        $path = $file->getRealPath();

        if (! $path || ! file_exists($path)) {
            throw ValidationException::withMessages([
                'file' => 'Le fichier importé est introuvable ou illisible.',
            ]);
        }

        $rows = match ($extension) {
            'xlsx' => $this->parseXlsx($path),
            'csv', 'txt' => $this->parseCsv($path),
            default => throw ValidationException::withMessages([
                'file' => 'Format non supporté. Veuillez importer un fichier Excel (.xlsx) ou CSV (.csv).',
            ]),
        };

        // Retirer les lignes totalement vides
        $rows = array_values(array_filter($rows, function (array $row): bool {
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    return true;
                }
            }

            return false;
        }));

        if (count($rows) === 0) {
            throw ValidationException::withMessages([
                'file' => 'Le fichier ne contient aucune donnée à importer.',
            ]);
        }

        // Détection des colonnes via la ligne d'en-tête
        $headerRow = $rows[0];
        $columnMap = $this->detectColumns($headerRow);

        $startIndex = 1;
        if ($columnMap === null) {
            // Pas d'en-tête reconnu : mapping positionnel par défaut
            $columnMap = [
                'name' => 0,
                'phone' => 1,
                'email' => 2,
                'address' => 3,
                'credit_limit' => 4,
                'current_debt' => 5,
                'notes' => 6,
            ];
            $startIndex = 0;
        }

        $importedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $errors = [];
        $totalRows = 0;

        DB::transaction(function () use (
            $rows,
            $startIndex,
            $columnMap,
            $tenantId,
            $onDuplicate,
            &$importedCount,
            &$updatedCount,
            &$skippedCount,
            &$errors,
            &$totalRows
        ) {
            for ($i = $startIndex; $i < count($rows); $i++) {
                $rowNumber = $i + 1;
                $row = $rows[$i];
                $totalRows++;

                $name = $this->getCell($row, $columnMap['name'] ?? null);
                if ($name === '') {
                    $errors[] = [
                        'row' => $rowNumber,
                        'message' => 'Le nom du client est manquant.',
                    ];
                    $skippedCount++;

                    continue;
                }

                $phone = $this->getCell($row, $columnMap['phone'] ?? null);
                $email = $this->getCell($row, $columnMap['email'] ?? null);
                $address = $this->getCell($row, $columnMap['address'] ?? null);
                $notes = $this->getCell($row, $columnMap['notes'] ?? null);

                $creditLimitRaw = $this->getCell($row, $columnMap['credit_limit'] ?? null);
                $creditLimit = $creditLimitRaw !== '' ? max(0, $this->parseIntegerFcfa($creditLimitRaw)) : 0;

                $currentDebtRaw = $this->getCell($row, $columnMap['current_debt'] ?? null);
                $currentDebt = $currentDebtRaw !== '' ? max(0, $this->parseIntegerFcfa($currentDebtRaw)) : 0;

                if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = [
                        'row' => $rowNumber,
                        'message' => "Adresse email invalide ({$email}) pour « {$name} ».",
                    ];
                    $skippedCount++;

                    continue;
                }

                // Recherche de doublon au sein du même tenant (par téléphone ou par nom exact insensible à la casse)
                $existing = Customer::where('tenant_id', $tenantId)
                    ->where(function ($q) use ($name, $phone) {
                        $q->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);
                        if ($phone !== '') {
                            $q->orWhere('phone', $phone);
                        }
                    })
                    ->first();

                if ($existing) {
                    if ($onDuplicate === 'update') {
                        $updateData = ['name' => $name];
                        if ($phone !== '') {
                            $updateData['phone'] = $phone;
                        }
                        if ($email !== '') {
                            $updateData['email'] = $email;
                        }
                        if ($address !== '') {
                            $updateData['address'] = $address;
                        }
                        if ($creditLimitRaw !== '') {
                            $updateData['credit_limit'] = $creditLimit;
                        }
                        if ($notes !== '') {
                            $updateData['notes'] = $notes;
                        }

                        $existing->update($updateData);
                        $updatedCount++;
                    } else {
                        $skippedCount++;
                    }

                    continue;
                }

                Customer::create([
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'phone' => $phone !== '' ? $phone : null,
                    'email' => $email !== '' ? $email : null,
                    'address' => $address !== '' ? $address : null,
                    'credit_limit' => $creditLimit,
                    'current_debt' => $currentDebt,
                    'notes' => $notes !== '' ? $notes : null,
                ]);

                $importedCount++;
            }
        });

        return [
            'imported_count' => $importedCount,
            'updated_count' => $updatedCount,
            'skipped_count' => $skippedCount,
            'total_rows' => $totalRows,
            'errors' => $errors,
        ];
    }

    /**
     * Générer un fichier modèle Excel (.xlsx) prêt à être rempli par l'utilisateur.
     */
    public function generateExcelTemplate(): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'eyescomp_clients_');
        $xlsxPath = $tempPath.'.xlsx';
        @unlink($tempPath);

        $rows = [
            ['Nom', 'Téléphone', 'Email', 'Adresse', 'Plafond Crédit (FCFA)', 'Dette Initiale (FCFA)', 'Notes'],
            ['AGBODJAN Pascal', '+229 97 11 22 33', 'pascal.agbodjan@exemple.bj', 'Cotonou - Cadjehoun', '100000', '0', 'Client grossiste fidèle'],
            ['HOUNTONDJI Clarisse', '+229 96 44 55 66', 'clarisse.h@exemple.bj', 'Abomey-Calavi', '50000', '15000', 'Solde reporté'],
        ];

        $sheetRowsXml = '';
        foreach ($rows as $rIdx => $row) {
            $rowNumber = $rIdx + 1;
            $cellsXml = '';
            foreach ($row as $cIdx => $value) {
                $colLetter = $this->columnIndexToLetter($cIdx);
                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                if ($rIdx > 0 && in_array($cIdx, [4, 5], true) && is_numeric($value)) {
                    $cellsXml .= "<c r=\"{$colLetter}{$rowNumber}\"><v>{$escaped}</v></c>";
                } else {
                    $styleAttr = $rIdx === 0 ? ' s="1"' : '';
                    $cellsXml .= "<c r=\"{$colLetter}{$rowNumber}\" t=\"inlineStr\"{$styleAttr}><is><t>{$escaped}</t></is></c>";
                }
            }
            $sheetRowsXml .= "<row r=\"{$rowNumber}\">{$cellsXml}</row>";
        }

        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Impossible de créer le fichier Excel modèle.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="Clients" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF0284C7"/></patternFill></fill>
  </fills>
  <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="2">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
  </cellXfs>
</styleSheet>');

        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <cols>
    <col min="1" max="1" width="26" customWidth="1"/>
    <col min="2" max="2" width="20" customWidth="1"/>
    <col min="3" max="3" width="26" customWidth="1"/>
    <col min="4" max="4" width="24" customWidth="1"/>
    <col min="5" max="6" width="22" customWidth="1"/>
    <col min="7" max="7" width="28" customWidth="1"/>
  </cols>
  <sheetData>'.$sheetRowsXml.'</sheetData>
</worksheet>');

        $zip->close();

        return $xlsxPath;
    }

    /**
     * Lire les lignes d'un fichier Excel (.xlsx) avec ZipArchive + SimpleXML.
     *
     * @return array<int, array<int, string>>
     *
     * @throws ValidationException
     */
    protected function parseXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => 'Impossible d’ouvrir le fichier Excel (.xlsx). Vérifiez qu’il n’est pas corrompu ou protégé par mot de passe.',
            ]);
        }

        try {
            // 1. Charger la table des chaînes partagées (sharedStrings.xml)
            $sharedStrings = [];
            $sharedXmlContent = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXmlContent !== false) {
                $sst = @simplexml_load_string($sharedXmlContent);
                if ($sst instanceof SimpleXMLElement) {
                    foreach ($sst->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } elseif (isset($si->r)) {
                            $text = '';
                            foreach ($si->r as $run) {
                                $text .= (string) ($run->t ?? '');
                            }
                            $sharedStrings[] = $text;
                        } else {
                            $sharedStrings[] = '';
                        }
                    }
                }
            }

            // 2. Localiser la première feuille de calcul
            $sheetPath = $this->resolveFirstSheetPath($zip);
            $sheetXmlContent = $zip->getFromName($sheetPath);
            if ($sheetXmlContent === false) {
                throw ValidationException::withMessages([
                    'file' => 'Aucune feuille de calcul trouvée dans le fichier Excel.',
                ]);
            }

            $sheet = @simplexml_load_string($sheetXmlContent);
            if (! $sheet instanceof SimpleXMLElement || ! isset($sheet->sheetData->row)) {
                return [];
            }

            $rows = [];
            foreach ($sheet->sheetData->row as $rowNode) {
                $rowCells = [];
                $maxCol = -1;

                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $colIndex = $ref !== '' ? $this->cellRefToColumnIndex($ref) : ($maxCol + 1);
                    if ($colIndex > $maxCol) {
                        $maxCol = $colIndex;
                    }

                    $type = (string) ($cell['t'] ?? '');
                    $value = '';

                    if ($type === 's') {
                        $idx = (int) ($cell->v ?? -1);
                        $value = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $value = (string) $cell->is->t;
                        } elseif (isset($cell->is->r)) {
                            foreach ($cell->is->r as $run) {
                                $value .= (string) ($run->t ?? '');
                            }
                        }
                    } else {
                        $value = (string) ($cell->v ?? '');
                    }

                    $rowCells[$colIndex] = trim($value);
                }

                if ($maxCol >= 0) {
                    $normalizedRow = [];
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $normalizedRow[] = $rowCells[$c] ?? '';
                    }
                    $rows[] = $normalizedRow;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * Lire un fichier CSV avec détection automatique du séparateur (;, ,, tab) et encodage UTF-8.
     *
     * @return array<int, array<int, string>>
     */
    protected function parseCsv(string $path): array
    {
        $content = file_get_contents($path);
        if ($content === false || $content === '') {
            return [];
        }

        // Retirer BOM UTF-8
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252, ISO-8859-1');
        }

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $firstLine = $lines[0] ?? '';

        $delimiter = ';';
        $counts = [
            ';' => substr_count($firstLine, ';'),
            ',' => substr_count($firstLine, ','),
            "\t" => substr_count($firstLine, "\t"),
        ];
        arsort($counts);
        $topDelimiter = array_key_first($counts);
        if ($topDelimiter !== null && $counts[$topDelimiter] > 0) {
            $delimiter = $topDelimiter;
        }

        $rows = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($v) => trim((string) $v), $data);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Associer les en-têtes du fichier aux champs Customer.
     *
     * @param  array<int, string>  $headerRow
     * @return array<string, int>|null
     */
    protected function detectColumns(array $headerRow): ?array
    {
        $map = [];

        foreach ($headerRow as $index => $rawHeader) {
            $normalized = Str::of($rawHeader)
                ->ascii()
                ->lower()
                ->replaceMatches('/[^a-z0-9]+/', ' ')
                ->trim()
                ->toString();

            if ($normalized === '') {
                continue;
            }

            if (in_array($normalized, ['nom', 'name', 'client', 'nom complet', 'raison sociale', 'nom client'], true) || Str::startsWith($normalized, 'nom')) {
                $map['name'] ??= $index;
            } elseif (Str::contains($normalized, ['tel', 'phone', 'contact', 'mobile', 'whatsapp', 'numero'])) {
                $map['phone'] ??= $index;
            } elseif (Str::contains($normalized, ['email', 'mail', 'courriel'])) {
                $map['email'] ??= $index;
            } elseif (Str::contains($normalized, ['adresse', 'address', 'quartier', 'ville', 'localisation'])) {
                $map['address'] ??= $index;
            } elseif (Str::contains($normalized, ['plafond', 'credit limit', 'limite'])) {
                $map['credit_limit'] ??= $index;
            } elseif (Str::contains($normalized, ['dette', 'debt', 'creance', 'solde'])) {
                $map['current_debt'] ??= $index;
            } elseif (Str::contains($normalized, ['note', 'observation', 'commentaire'])) {
                $map['notes'] ??= $index;
            }
        }

        return isset($map['name']) ? $map : null;
    }

    protected function resolveFirstSheetPath(ZipArchive $zip): string
    {
        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name && Str::startsWith($name, 'xl/worksheets/sheet') && Str::endsWith($name, '.xml')) {
                return $name;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    protected function cellRefToColumnIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $matches)) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    protected function columnIndexToLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }

    /**
     * @param  array<int, string>  $row
     */
    protected function getCell(array $row, ?int $index): string
    {
        if ($index === null || ! array_key_exists($index, $row)) {
            return '';
        }

        return trim((string) $row[$index]);
    }

    protected function parseIntegerFcfa(string $value): int
    {
        $cleaned = preg_replace('/[^\d\-]/', '', $value);

        return $cleaned !== null && $cleaned !== '' && $cleaned !== '-' ? (int) $cleaned : 0;
    }
}
