<?php

namespace App\Exports;

use App\Models\Vote;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class VotesExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    public function collection(): Collection
    {
        return Vote::with('nomination')->latest()->get();
    }

    public function headings(): array
    {
        return [
            'Vote ID',
            'Nominee',
            'Tokens Spent',
            'Commission (KES)',
            'Guest Phone',
            'IP Address',
            'Voted At',
        ];
    }

    public function map($vote): array
    {
        return [
            $vote->id,
            $vote->nomination->name ?? '—',
            $vote->tokens_spent,
            $vote->commission_earned_kes,
            $vote->guest_phone ?? '',
            $vote->ip_address ?? '',
            $vote->created_at?->toDateTimeString(),
        ];
    }
}
