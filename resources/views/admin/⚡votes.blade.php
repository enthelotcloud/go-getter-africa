<?php

use App\Models\Nomination;
use App\Models\Vote;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\DB;

new class extends Component {
    use WithPagination;

    /* ---------- filters ---------- */
    public string $search = '';
    public string $filter = 'all'; // all | mpesa | manual | dummy

    /* ---------- manual award state ---------- */
    public bool $showManualModal = false;
    public string $nominationSearch = '';
    public ?int $selectedNominationId = null;
    public string $selectedNominationLabel = '';
    public int $manualVotes = 1;
    public string $payerName = '';
    public string $payerPhone = '';
    public string $paymentMethod = 'bank'; // bank | cash | other
    public string $manualNotes = '';

    /* ---------- STATS ---------- */

    #[Computed]
    public function stats(): array
    {
        return [
            'total'    => (int) Vote::sum('tokens_spent'),
            'today'    => (int) Vote::whereDate('created_at', today())->sum('tokens_spent'),
            'mpesa'    => (int) Vote::where('source', 'mpesa')->sum('tokens_spent'),
            'manual'   => (int) Vote::where('source', 'manual')->sum('tokens_spent'),
            'dummy'    => (int) Vote::where('source', 'dummy')->sum('tokens_spent'),
            'records'  => Vote::count(),
        ];
    }

    /* ---------- TABLE ---------- */

    #[Computed]
    public function votes()
    {
        return Vote::with(['nomination', 'transaction'])
            ->when($this->search !== '', function ($q) {
                $term = '%' . $this->search . '%';
                $q->where(function ($q2) use ($term) {
                    $q2->where('guest_phone', 'like', $term)
                       ->orWhere('payer_name', 'like', $term)
                       ->orWhere('payer_phone', 'like', $term)
                       ->orWhereHas('nomination', function ($q3) use ($term) {
                           $q3->where('name', 'like', $term)
                              ->orWhere('code', 'like', $term);
                       });
                });
            })
            ->when($this->filter !== 'all', fn ($q) => $q->where('source', $this->filter))
            ->latest()
            ->paginate(20);
    }

    /* ---------- NOMINEE SEARCH ---------- */

    #[Computed]
    public function nomineeResults()
    {
        if (strlen(trim($this->nominationSearch)) < 2) {
            return collect();
        }
        $term = '%' . $this->nominationSearch . '%';

        return Nomination::with('category')
            ->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                  ->orWhere('code', 'like', $term);
            })
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    public function selectNomination(int $id): void
    {
        $nom = Nomination::find($id);
        if (! $nom) return;

        $this->selectedNominationId    = $nom->id;
        $this->selectedNominationLabel = "{$nom->name} ({$nom->code})";
        $this->nominationSearch        = $this->selectedNominationLabel;
    }

    public function clearNomination(): void
    {
        $this->selectedNominationId    = null;
        $this->selectedNominationLabel = '';
        $this->nominationSearch        = '';
    }

    /* ---------- MANUAL AWARD MODAL ---------- */

    public function openManualModal(?int $nominationId = null): void
    {
        $this->resetValidation();
        $this->reset([
            'nominationSearch', 'selectedNominationId', 'selectedNominationLabel',
            'manualVotes', 'payerName', 'payerPhone', 'paymentMethod', 'manualNotes',
        ]);
        $this->manualVotes     = 1;
        $this->paymentMethod   = 'bank';

        if ($nominationId) {
            $this->selectNomination($nominationId);
        }

        $this->showManualModal = true;
    }

    public function closeManualModal(): void
    {
        $this->showManualModal = false;
        $this->resetValidation();
    }

    public function awardManualVotes(): void
    {
        $this->validate([
            'selectedNominationId' => 'required|exists:nominations,id',
            'manualVotes'          => 'required|integer|min:1|max:1000000',
            'payerName'            => 'required|string|min:2|max:120',
            'payerPhone'           => 'nullable|string|max:30',
            'paymentMethod'        => 'required|in:bank,cash,other',
            'manualNotes'          => 'required|string|min:3|max:500',
        ], [
            'selectedNominationId.required' => 'Please select a nominee from the search results.',
        ]);

        $nom = Nomination::findOrFail($this->selectedNominationId);

        DB::transaction(function () use ($nom) {
            Vote::create([
                'user_id'                => null,
                'guest_phone'            => 'MANUAL',
                'source'                 => 'manual',
                'payer_name'             => $this->payerName,
                'payer_phone'            => $this->payerPhone ?: null,
                'payment_method'         => $this->paymentMethod,
                'notes'                  => $this->manualNotes,
                'awarded_by'             => auth()->id(),
                'nomination_id'          => $nom->id,
                'nomination_category_id' => $nom->nomination_category_id,
                'tokens_spent'           => $this->manualVotes,
                'commission_earned_kes'  => 0,
                'transaction_id'         => null,
                'ip_address'             => request()->ip(),
            ]);

            $nom->increment('total_votes', $this->manualVotes);
        });

        $count = $this->manualVotes;
        $name  = $nom->name;

        $this->showManualModal = false;
        $this->reset([
            'nominationSearch', 'selectedNominationId', 'selectedNominationLabel',
            'manualVotes', 'payerName', 'payerPhone', 'paymentMethod', 'manualNotes',
        ]);
        session()->flash('message', number_format($count) . " manual vote(s) awarded to {$name}.");
    }

    /* ---------- RESET PAGINATION ON FILTER ---------- */

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingFilter(): void { $this->resetPage(); }
};
?>

<div class="max-w-7xl mx-auto text-gray-200">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 mb-6">
        <div>
            <h2 class="text-3xl font-bold text-white tracking-tight">Votes Ledger</h2>
            <p class="text-sm text-gray-400 mt-1">Every vote in one place. Award manual votes for bank/cash payments.</p>
        </div>
        <button wire:click="openManualModal"
                class="px-5 py-2.5 bg-yellow-500 text-gray-900 font-semibold rounded-lg hover:bg-yellow-400 transition-colors shadow-lg shadow-yellow-500/20 flex items-center gap-2 self-start sm:self-auto">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Award Manual Votes
        </button>
    </div>

    {{-- Flash --}}
    @if (session()->has('message'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3500)"
             class="p-4 mb-6 text-sm text-green-900 bg-green-400 rounded-lg flex items-center justify-between border border-green-500 shadow-lg shadow-green-500/10">
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                {{ session('message') }}
            </div>
            <button @click="show = false" class="text-green-900 hover:text-green-800">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4">
            <div class="text-xs text-gray-400 uppercase tracking-wider">Total Votes</div>
            <div class="text-2xl font-bold text-white mt-1">{{ number_format($this->stats['total']) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">{{ number_format($this->stats['records']) }} records</div>
        </div>
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4">
            <div class="text-xs text-gray-400 uppercase tracking-wider">Today</div>
            <div class="text-2xl font-bold text-green-400 mt-1">{{ number_format($this->stats['today']) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">since midnight</div>
        </div>
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4">
            <div class="text-xs text-gray-400 uppercase tracking-wider">M-PESA</div>
            <div class="text-2xl font-bold text-emerald-400 mt-1">{{ number_format($this->stats['mpesa']) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">paid via STK</div>
        </div>
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4">
            <div class="text-xs text-gray-400 uppercase tracking-wider">Manual</div>
            <div class="text-2xl font-bold text-blue-400 mt-1">{{ number_format($this->stats['manual']) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">admin awarded</div>
        </div>
        <div class="bg-gray-800 border border-gray-700 rounded-xl p-4">
            <div class="text-xs text-gray-400 uppercase tracking-wider">Dummy</div>
            <div class="text-2xl font-bold text-purple-400 mt-1">{{ number_format($this->stats['dummy']) }}</div>
            <div class="text-[11px] text-gray-500 mt-0.5">test entries</div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="bg-gray-800 border border-gray-700 rounded-xl p-4 mb-4 flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="flex-1 relative">
            <svg class="w-4 h-4 text-gray-500 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
            </svg>
            <input type="text" wire:model.live.debounce.300ms="search"
                   placeholder="Search nominee, code, phone, or payer name…"
                   class="w-full bg-gray-900 border border-gray-600 rounded-lg text-sm text-white pl-9 pr-3 py-2.5 focus:ring-yellow-500 focus:border-yellow-500">
        </div>
        <div class="flex flex-wrap gap-1.5">
            @foreach (['all' => 'All', 'mpesa' => 'M-PESA', 'manual' => 'Manual', 'dummy' => 'Dummy'] as $key => $label)
                <button wire:click="$set('filter', '{{ $key }}')"
                        class="px-3 py-1.5 text-xs font-bold rounded-lg transition-colors {{ $filter === $key
                            ? 'bg-yellow-500 text-gray-900'
                            : 'bg-gray-900 text-gray-400 hover:text-white border border-gray-700' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-gray-800 rounded-xl shadow-xl border border-gray-700 overflow-hidden">
        @if ($this->votes->count() > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-700">
                    <thead class="bg-gray-900/50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">#</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Nominee</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Source</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Votes</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Payer</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Notes</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">When</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-700">
                        @foreach ($this->votes as $vote)
                            <tr wire:key="vote-{{ $vote->id }}" class="hover:bg-gray-700/40 transition-colors">
                                <td class="px-4 py-3 text-xs text-gray-500 font-mono">#{{ $vote->id }}</td>
                                <td class="px-4 py-3">
                                    <div class="text-sm font-bold text-white">{{ $vote->nomination->name ?? '— deleted —' }}</div>
                                    <div class="text-xs text-gray-500 font-mono">{{ $vote->nomination->code ?? '' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    @php
                                        $badge = match($vote->source) {
                                            'manual' => ['Manual', 'bg-blue-500/15 text-blue-300 border-blue-500/30'],
                                            'dummy'  => ['Dummy',  'bg-purple-500/15 text-purple-300 border-purple-500/30'],
                                            default  => ['M-PESA', 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'],
                                        };
                                    @endphp
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded border {{ $badge[1] }}">
                                        {{ $badge[0] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-sm font-bold text-white">
                                    {{ number_format($vote->tokens_spent) }}
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    @if ($vote->source === 'manual')
                                        <div class="text-white font-semibold">{{ $vote->payer_name }}</div>
                                        <div class="text-gray-500">
                                            {{ $vote->payer_phone ?? '' }}
                                            @if ($vote->payment_method)
                                                · <span class="uppercase">{{ $vote->payment_method }}</span>
                                            @endif
                                        </div>
                                    @elseif ($vote->guest_phone && !in_array($vote->guest_phone, ['MANUAL','DUMMY']))
                                        <div class="text-gray-300 font-mono">{{ $vote->guest_phone }}</div>
                                    @else
                                        <span class="text-gray-600">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-400 max-w-xs">
                                    {{ $vote->notes ? \Illuminate\Support\Str::limit($vote->notes, 60) : '—' }}
                                </td>
                                <td class="px-4 py-3 text-xs text-gray-400 whitespace-nowrap">
                                    <div>{{ $vote->created_at->format('M d, Y') }}</div>
                                    <div class="text-gray-600">{{ $vote->created_at->format('H:i') }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($this->votes->hasPages())
                <div class="p-4 border-t border-gray-700 bg-gray-900/30">
                    {{ $this->votes->links() }}
                </div>
            @endif
        @else
            <div class="py-20 text-center">
                <div class="text-gray-500 text-sm">No votes found for the current filters.</div>
            </div>
        @endif
    </div>

    {{-- Manual Award Modal --}}
    <div x-data="{ show: @entangle('showManualModal') }" x-show="show" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="flex items-center justify-center min-h-screen px-4 py-10">
            <div class="fixed inset-0 bg-gray-900/80 backdrop-blur-sm" @click="show = false"></div>
            <div class="relative w-full max-w-lg bg-gray-800 border border-blue-500/40 rounded-xl shadow-2xl">
                <form wire:submit="awardManualVotes">

                    <div class="px-6 py-5 border-b border-gray-700 bg-gray-900/30 flex justify-between items-center rounded-t-xl">
                        <div class="flex items-center gap-3">
                            <div class="h-10 w-10 rounded-full bg-blue-500/20 border border-blue-500/40 flex items-center justify-center">
                                <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-white">Award Manual Votes</h3>
                                <p class="text-xs text-gray-400">For bank, cash, or offline payments</p>
                            </div>
                        </div>
                        <button type="button" @click="show = false" class="text-gray-400 hover:text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="px-6 py-5 space-y-4 max-h-[70vh] overflow-y-auto">

                        {{-- Nominee picker --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-300 mb-1">Nominee *</label>

                            @if ($selectedNominationId)
                                <div class="flex items-center justify-between bg-green-500/10 border border-green-500/30 rounded-lg px-4 py-3">
                                    <div>
                                        <div class="text-sm font-bold text-white">{{ $selectedNominationLabel }}</div>
                                        <div class="text-xs text-green-400">Selected</div>
                                    </div>
                                    <button type="button" wire:click="clearNomination"
                                            class="text-gray-400 hover:text-white text-xs font-bold">
                                        Change
                                    </button>
                                </div>
                            @else
                                <div class="relative">
                                    <input type="text" wire:model.live.debounce.300ms="nominationSearch"
                                           placeholder="Type nominee name or voting code…"
                                           class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-2.5 focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                    @if ($this->nomineeResults->count() > 0)
                                        <div class="absolute z-10 mt-1 w-full bg-gray-900 border border-gray-600 rounded-lg shadow-2xl max-h-64 overflow-y-auto">
                                            @foreach ($this->nomineeResults as $nom)
                                                <button type="button"
                                                        wire:click="selectNomination({{ $nom->id }})"
                                                        class="w-full text-left px-4 py-2.5 hover:bg-gray-700 border-b border-gray-800 last:border-0">
                                                    <div class="text-sm font-bold text-white">{{ $nom->name }}</div>
                                                    <div class="text-xs text-gray-400">
                                                        <span class="font-mono text-yellow-500">{{ $nom->code }}</span>
                                                        · {{ $nom->category->name ?? 'Uncategorized' }}
                                                        · {{ number_format($nom->total_votes) }} votes
                                                    </div>
                                                </button>
                                            @endforeach
                                        </div>
                                    @elseif (strlen(trim($nominationSearch)) >= 2)
                                        <div class="absolute z-10 mt-1 w-full bg-gray-900 border border-gray-600 rounded-lg px-4 py-3 text-sm text-gray-500">
                                            No nominees match "{{ $nominationSearch }}".
                                        </div>
                                    @endif
                                </div>
                            @endif
                            @error('selectedNominationId') <span class="text-xs text-red-400 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        {{-- Votes + payment method --}}
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-300 mb-1">Number of Votes *</label>
                                <input type="number" wire:model="manualVotes" min="1"
                                       class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-2.5 font-mono focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                @error('manualVotes') <span class="text-xs text-red-400 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-300 mb-1">Payment Method *</label>
                                <select wire:model="paymentMethod"
                                        class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-2.5 focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                    <option value="bank">Bank Transfer</option>
                                    <option value="cash">Cash</option>
                                    <option value="other">Other</option>
                                </select>
                                @error('paymentMethod') <span class="text-xs text-red-400 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- Payer details --}}
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-300 mb-1">Payer Name *</label>
                                <input type="text" wire:model="payerName" placeholder="e.g. Jane Wanjiru"
                                       class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-2.5 focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                @error('payerName') <span class="text-xs text-red-400 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-300 mb-1">Payer Phone</label>
                                <input type="text" wire:model="payerPhone" placeholder="Optional"
                                       class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-2.5 focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                @error('payerPhone') <span class="text-xs text-red-400 mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- Notes --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-300 mb-1">Reference / Notes *</label>
                            <textarea wire:model="manualNotes" rows="3"
                                      placeholder="e.g. Bank ref #123456 — KCB deposit on 2025-01-12"
                                      class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-2.5 focus:ring-blue-500 focus:border-blue-500 sm:text-sm"></textarea>
                            <p class="text-xs text-gray-500 mt-1">Include the bank reference, M-PESA code, or cash receipt. This is kept for auditing.</p>
                            @error('manualNotes') <span class="text-xs text-red-400 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                    </div>

                    <div class="px-6 py-4 bg-gray-900/50 border-t border-gray-700 flex justify-end gap-3 rounded-b-xl">
                        <button type="button" @click="show = false"
                                class="px-5 py-2.5 border border-gray-600 rounded-lg text-sm font-medium text-gray-300 hover:bg-gray-700">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="awardManualVotes"
                                class="px-5 py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-sm font-bold rounded-lg shadow-lg shadow-blue-600/30 disabled:opacity-60">
                            <span wire:loading.remove wire:target="awardManualVotes">Award Votes</span>
                            <span wire:loading wire:target="awardManualVotes">Awarding…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
