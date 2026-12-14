<?php

namespace App\Exports;

use App\Models\Nomination;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class NominationVotesExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    public function collection(): Collection
    {
        return Nomination::with('category')
            ->orderByDesc('total_votes')
            ->get();
    }

    public function headings(): array
    {
        return [
            'ID',
            'Nominee Name',
            'Code',
            'Category',
            'Company / Show',
            'Total Votes',
            'Active',
            'Created At',
        ];
    }

    public function map($nomination): array
    {
        return [
            $nomination->id,
            $nomination->name,
            $nomination->code,
            $nomination->category->name ?? 'Uncategorized',
            $nomination->company_or_show ?? '',
            $nomination->total_votes,
            $nomination->is_active ? 'Yes' : 'No',
            $nomination->created_at?->toDateTimeString(),
        ];
    }
}
