<?php
// This class lays out the office report using the bundled PDF library.

require_once __DIR__ . '/../vendor/fpdf/fpdf.php';

// Core Helvetica uses the Western European character set, including Philippine names with ñ.
class OfficeReport extends FPDF
{
    public function Header()
    {
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell(0, 5, 'Republic of the Philippines  /  Province of Benguet', 0, 1, 'C');
        $this->SetFont('Helvetica', 'B', 15);
        $this->Cell(0, 8, 'Municipality of Atok', 0, 1, 'C');
        $this->SetFont('Helvetica', '', 11);
        $this->Cell(0, 7, 'Municipal Disaster Risk Reduction and Management Office', 0, 1, 'C');
        $this->SetDrawColor(0, 0, 0);
        $this->Line(17, $this->GetY() + 1, 193, $this->GetY() + 1);
        $this->Ln(4);
    }

    public function Footer()
    {
        $this->SetY(-16);
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Helvetica', '', 9);
        $this->Cell(0, 7, 'Page ' . $this->PageNo() . ' of {nb}', 'T', 0, 'R');
    }

    public function section($heading)
    {
        if ($this->GetY() > 251) {
            $this->AddPage();
        }
        $this->SetTextColor(0, 0, 0);
        $this->SetDrawColor(0, 0, 0);
        $this->SetFillColor(238, 238, 238);
        $this->SetFont('Helvetica', 'B', 11);
        $this->MultiCell(0, 7, $heading, 1, 'L', true);
    }

    // Each row has two or three short fields. Reserve space before drawing its borders.
    public function fields(array $fields)
    {
        $width = 176 / count($fields);
        $this->SetFont('Helvetica', '', 10);
        $lines = 1;
        foreach ($fields as $value) {
            $text = iconv('UTF-8', 'Windows-1252//TRANSLIT', (string)$value);
            $lines = max($lines, count($this->wrapReportText($text, $width - 5)));
        }
        if ($this->GetY() + 8 + 5 * $lines > 273) {
            $this->AddPage();
        }
        $top = $this->GetY();
        $bottom = $top;
        $this->SetTextColor(0, 0, 0);
        $this->SetDrawColor(0, 0, 0);
        $left = 17;

        foreach ($fields as $label => $value) {
            $this->SetXY($left + 1, $top + 1);
            $this->SetFont('Helvetica', 'B', 8);
            $this->Cell($width - 2, 5, $label);
            $this->SetXY($left + 1, $top + 6);
            $this->SetFont('Helvetica', '', 10);
            $text = iconv('UTF-8', 'Windows-1252//TRANSLIT', (string) $value);
            $this->MultiCell($width - 2, 5, $text, 0, 'L');
            $bottom = max($bottom, $this->GetY() + 1);
            $left += $width;
        }
        for ($column = 0; $column < count($fields); $column++) {
            $this->Rect(17 + $column * $width, $top, $width, $bottom - $top);
        }
        $this->SetXY(17, $bottom);
    }

    public function lineText($text)
    {
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Helvetica', '', 10);
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        $this->MultiCell(0, 5, $encoded, 0, 'L');
    }

    public function table(array $headers, array $rows, array $widths)
    {
        $this->tableRow($headers, $widths, $headers, true, 0);

        foreach ($rows as $index => $row) {
            $this->tableRow($row, $widths, $headers, false, $index);
        }
    }

    private function tableRow(
        array $values,
        array $widths,
        array $headers,
        bool $heading,
        int $rowNumber
    ): void {
        $this->SetFont('Helvetica', $heading ? 'B' : '', $heading ? 8 : 9);
        $wrapped = [];
        $lineCount = 1;

        foreach ($values as $index => $value) {
            $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT', (string) $value);
            $lines = $this->wrapReportText($encoded, $widths[$index] - 4);
            $wrapped[] = $lines;
            $lineCount = max($lineCount, count($lines));
        }
        $height = $lineCount * 4.5 + 2;

        if (!$heading && $this->GetY() + $height > 273) {
            $this->AddPage();
            $this->tableRow($headers, $widths, $headers, true, 0);
            $this->SetFont('Helvetica', '', 9);
        }

        $top = $this->GetY();
        $left = 17;

        foreach ($widths as $index => $width) {
            if ($heading) {
                $this->SetFillColor(232, 238, 243);
            } elseif ($rowNumber % 2 === 0) {
                $this->SetFillColor(247, 249, 250);
            } else {
                $this->SetFillColor(255, 255, 255);
            }
            $this->Rect($left, $top, $width, $height, 'DF');
            $this->SetXY($left + 2, $top + 1);
            foreach ($wrapped[$index] as $line => $text) {
                $this->SetXY($left + 2, $top + 1 + $line * 4.5);
                $this->Cell($width - 4, 4.5, $text);
            }
            $left += $width;
        }
        $this->SetY($top + $height);
    }

    private function wrapReportText(string $text, float $width): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->GetStringWidth($candidate) > $width) {
                $lines[] = $line;
                $line = '';
            }
            while ($this->GetStringWidth($word) > $width) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $piece = '';

                foreach (str_split($word) as $character) {
                    if ($piece !== '' && $this->GetStringWidth($piece . $character) > $width) {
                        break;
                    }
                    $piece .= $character;
                }
                $lines[] = $piece;
                $word = substr($word, strlen($piece));
            }
            $line = $line === '' ? $word : $line . ' ' . $word;
        }
        if ($line !== '' || !$lines) {
            $lines[] = $line;
        }
        return $lines;
    }

    public function signatureBlock(array $roles)
    {
        if ($this->GetY() + 28 > 273) {
            $this->AddPage();
        }
        $this->Ln(3);
        $top = $this->GetY();
        $width = 176 / count($roles);
        $this->SetDrawColor(0, 0, 0);
        $this->SetTextColor(0, 0, 0);

        foreach ($roles as $index => $role) {
            $left = 17 + $index * $width;
            $this->Line($left + 2, $top + 10, $left + $width - 2, $top + 10);
            $this->SetXY($left + 2, $top + 12);
            $this->SetFont('Helvetica', 'B', 9);
            $this->Cell($width - 4, 5, $role, 0, 1, 'C');
            $this->SetXY($left + 2, $top + 18);
            $this->SetFont('Helvetica', '', 8);
            $this->Cell($width - 4, 4, 'Signature / date', 0, 0, 'C');
        }
        $this->SetY($top + 25);
    }
}

function startOfficeReport($title)
{
    $pdf = new OfficeReport('P', 'mm', 'A4');
    $pdf->SetMargins(17, 15, 17);
    $pdf->SetAutoPageBreak(true, 22);
    $pdf->AliasNbPages();
    $pdf->SetTitle($title);
    $pdf->AddPage();
    $pdf->section($title);
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $pdf->lineText('Generated ' . $now->format('Y-m-d H:i') . ' Philippine time');

    return $pdf;
}

function printHistoryList($title, $scope, $headers, $rows, $widths)
{
    $pdf = startOfficeReport($title);
    $pdf->lineText($scope);
    $pdf->lineText('Matching entries: ' . count($rows));
    $pdf->table($headers, $rows, $widths);
    $pdf->Output('I', 'history-list.pdf');
    exit;
}
