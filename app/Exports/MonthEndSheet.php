<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One sheet of the month pack: rows as given, the first in bold. */
class MonthEndSheet implements FromArray, ShouldAutoSize, WithStrictNullComparison, WithStyles, WithTitle
{
    protected $title;

    protected $rows;

    protected $head;

    public function __construct($title, array $rows, $head = true)
    {
        $this->title = mb_substr(preg_replace('#[\\\\/?*\[\]:]#', ' ', (string) $title), 0, 31);
        $this->rows = $rows;
        $this->head = $head;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function styles(Worksheet $sheet)
    {
        return $this->head ? [1 => ['font' => ['bold' => true]]] : [1 => ['font' => ['bold' => true, 'size' => 13]]];
    }
}
