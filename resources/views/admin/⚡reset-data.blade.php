<?php

use App\Exports\NominationVotesExport;
use App\Exports\VotesExport;
use App\Models\Nomination;
use App\Models\NominationCategory;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\Vote;
use App\Models\Wallet;
use Livewire\Component;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

new class extends Component {
    public bool $showModal = false;
    public ?string $resetType = null;
    public string $password = '';
    public string $errorMessage = '';

    #[Computed]
    public function stats(): array
    {
        return [
            'categories'   => NominationCategory::count(),
            'nominations'  => Nomination::count(),
            'votes'        => Vote::count(),
            'transactions' => Transaction::count(),
            'payouts'      => Transaction::whereIn('type', ['b2c_withdrawal', 'admin_withdrawal'])->count(),
            'wallets'      => Wallet::count(),
        ];
    }

    /* ========== NEW: voting pause ========== */

    #[Computed]
    public function votingPaused(): bool
    {
        return Setting::where('key', 'voting_paused')->value('value') === '1';
    }

    public function togglePause(): void
    {
        $paused = $this->votingPaused;

        Setting::updateOrCreate(
            ['key' => 'voting_paused'],
            ['value' => $paused ? '0' : '1']
        );

        // Unlist every nominee from public pages when pausing, restore when resuming.
        Nomination::query()->update(['is_active' => $paused]);

        unset($this->votingPaused);
        session()->flash('message', $paused
            ? 'Voting resumed — nominees re-activated.'
            : 'Voting paused — all nominees unlisted.');
    }

    /* ========== NEW: exports ========== */

    public function exportNominationVotes()
    {
        return Excel::download(
            new NominationVotesExport(),
            'nomination-votes-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function exportVotes()
    {
        return Excel::download(
            new VotesExport(),
            'votes-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    /* ========== NEW: export-and-reset ========== */

    public function exportAndExecute()
    {
        if ($this->password !== '1001') {
            $this->errorMessage = 'Incorrect password. Access denied.';
            return;
        }

        // Save backup to disk BEFORE deleting anything.
        $rows = Nomination::with('category')
            ->orderByDesc('total_votes')
            ->get()
            ->map(fn ($n) => [
                $n->id,
                $n->name,
                $n->code,
                $n->category->name ?? 'Uncategorized',
                $n->company_or_show ?? '',
                $n->total_votes,
                $n->is_active ? 'Yes' : 'No',
                $n->created_at?->toDateTimeString(),
            ])
            ->toArray();

        $filename = 'backup-' . now()->format('Ymd-His') . '.csv';
        $tempPath = storage_path('app/' . $filename);
        $handle   = fopen($tempPath, 'w');

        fputcsv($handle, [
            'ID', 'Nominee Name', 'Code', 'Category',
            'Company / Show', 'Total Votes', 'Active', 'Created At',
        ]);

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        // Now run the reset.
        $type = $this->resetType;

        try {
            DB::transaction(function () use ($type) {
                match ($type) {
                    'categories' => $this->resetCategories(),
                    'nominees'   => $this->resetNominations(),
                    'payouts'    => $this->resetPayouts(),
                    'all'        => $this->resetAll(),
                    default      => null,
                };
            });
        } catch (\Throwable $e) {
            @unlink($tempPath);
            $this->errorMessage = 'Error: ' . $e->getMessage();
            return;
        }

        $this->closeModal();
        session()->flash('message', 'Backup downloaded and reset completed.');

        return response()->download($tempPath)->deleteFileAfterSend(true);
    }

    public function openModal(string $type): void
    {
        $this->resetType    = $type;
        $this->password     = '';
        $this->errorMessage = '';
        $this->showModal    = true;
    }

    public function closeModal(): void
    {
        $this->showModal    = false;
        $this->password     = '';
        $this->errorMessage = '';
        $this->resetType    = null;
    }

    public function execute(): void
    {
        if ($this->password !== '1001') {
            $this->errorMessage = 'Incorrect password. Access denied.';
            return;
        }

        $type = $this->resetType;

        try {
            DB::transaction(function () use ($type) {
                match ($type) {
                    'categories' => $this->resetCategories(),
                    'nominees'   => $this->resetNominations(),
                    'payouts'    => $this->resetPayouts(),
                    'all'        => $this->resetAll(),
                    default      => null,
                };
            });

            $this->closeModal();
            session()->flash('message', $this->successMessage($type));
        } catch (\Throwable $e) {
            $this->errorMessage = 'Error: ' . $e->getMessage();
        }
    }

    private function resetCategories(): void
    {
        Nomination::whereIn('nomination_category_id', NominationCategory::pluck('id'))
            ->get()
            ->each(function ($nom) {
                if ($nom->profile_image) {
                    Storage::disk('public')->delete($nom->profile_image);
                }
            });

        NominationCategory::query()->each(function ($cat) {
            if ($cat->thumbnail) {
                Storage::disk('public')->delete($cat->thumbnail);
            }
            $cat->delete();
        });
    }

    private function resetNominations(): void
    {
        Nomination::query()->each(function ($nom) {
            if ($nom->profile_image) {
                Storage::disk('public')->delete($nom->profile_image);
            }
            $nom->delete();
        });
    }

    private function resetPayouts(): void
    {
        Transaction::whereIn('type', ['b2c_withdrawal', 'admin_withdrawal'])->delete();
    }

    private function resetAll(): void
    {
        Vote::query()->delete();
        Transaction::query()->delete();

        Nomination::query()->each(function ($nom) {
            if ($nom->profile_image) {
                Storage::disk('public')->delete($nom->profile_image);
            }
            $nom->delete();
        });

        NominationCategory::query()->each(function ($cat) {
            if ($cat->thumbnail) {
                Storage::disk('public')->delete($cat->thumbnail);
            }
            $cat->delete();
        });

        // Reset balances but keep wallet rows (users stay intact)
        Wallet::query()->update(['token_balance' => 0, 'kes_balance' => 0]);
    }

    private function successMessage(?string $type): string
    {
        return match ($type) {
            'categories' => 'All nomination categories have been deleted.',
            'nominees'   => 'All nominees have been deleted.',
            'payouts'    => 'All payout logs have been cleared.',
            'all'        => 'System wiped clean. Ready for the next event.',
            default      => 'Operation completed.',
        };
    }
};
?>

<div class="max-w-7xl mx-auto text-gray-200">

    {{-- Header --}}
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-white tracking-tight">System Reset</h2>
        <p class="text-sm text-gray-400 mt-1">
            Wipe data between events. All actions require the master password and cannot be undone.
        </p>
    </div>

    {{-- Flash --}}
    @if (session()->has('message'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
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

    {{-- ========== NEW: Pause toggle + Export buttons ========== --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">

        {{-- Pause/Resume --}}
        <div class="p-5 rounded-2xl border {{ $this->votingPaused ? 'bg-yellow-500/10 border-yellow-500/40' : 'bg-gray-800 border-gray-700' }}">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <div class="font-bold text-white">
                        {{ $this->votingPaused ? 'Voting is PAUSED' : 'Voting is LIVE' }}
                    </div>
                    <div class="text-xs text-gray-400 mt-1">
                        {{ $this->votingPaused ? 'All nominees are hidden from public pages.' : 'Nominees are accepting votes.' }}
                    </div>
                </div>
                <button wire:click="togglePause" wire:loading.attr="disabled" wire:target="togglePause"
                        class="px-4 py-2 text-sm font-bold rounded-lg shrink-0 transition-colors {{ $this->votingPaused
                            ? 'bg-green-600 hover:bg-green-500 text-white shadow-lg shadow-green-600/30'
                            : 'bg-yellow-500 hover:bg-yellow-400 text-gray-900 shadow-lg shadow-yellow-500/20' }}">
                    <span wire:loading.remove wire:target="togglePause">
                        {{ $this->votingPaused ? 'Resume Voting' : 'Pause Voting' }}
                    </span>
                    <span wire:loading wire:target="togglePause">…</span>
                </button>
            </div>
        </div>

        {{-- Export only --}}
        <div class="p-5 rounded-2xl bg-gray-800 border border-gray-700">
            <div class="font-bold text-white mb-3">Download data (no delete)</div>
            <div class="flex flex-wrap gap-2">
                <button wire:click="exportNominationVotes" wire:loading.attr="disabled" wire:target="exportNominationVotes"
                        class="px-4 py-2 bg-yellow-500 hover:bg-yellow-400 text-gray-900 text-sm font-bold rounded-lg transition-colors disabled:opacity-60">
                    <span wire:loading.remove wire:target="exportNominationVotes">Nominees &amp; Votes (.xlsx)</span>
                    <span wire:loading wire:target="exportNominationVotes">Building…</span>
                </button>
                <button wire:click="exportVotes" wire:loading.attr="disabled" wire:target="exportVotes"
                        class="px-4 py-2 bg-gray-700 hover:bg-gray-600 text-white text-sm font-bold rounded-lg border border-gray-600 transition-colors disabled:opacity-60">
                    <span wire:loading.remove wire:target="exportVotes">Vote Log (.xlsx)</span>
                    <span wire:loading wire:target="exportVotes">Building…</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Warning banner --}}
    <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-300 flex items-start gap-3">
        <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
        </svg>
        <div>
            <div class="font-semibold">Danger zone</div>
            <div class="text-xs mt-0.5 text-red-300/80">These actions permanently delete data. Take a database backup before continuing.</div>
        </div>
    </div>

    {{-- Reset cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

        {{-- Categories --}}
        <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 shadow-xl">
            <div class="flex items-start justify-between mb-4">
                <div>
                    <h3 class="text-lg font-bold text-white">Reset Categories</h3>
                    <p class="text-xs text-gray-400 mt-1">Deletes all nomination categories and their thumbnails.</p>
                </div>
                <div class="h-11 w-11 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2"/>
                    </svg>
                </div>
            </div>
            <div class="flex items-center justify-between">
                <div class="text-sm text-gray-400">
                    Currently: <span class="text-white font-mono font-bold">{{ number_format($this->stats['categories']) }}</span> categories
                </div>
                <button wire:click="openModal('categories')"
                        class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-bold rounded-lg transition-colors">
                    Reset Categories
                </button>
            </div>
        </div>

        {{-- Nominees --}}
        <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 shadow-xl">
            <div class="flex items-start justify-between mb-4">
                <div>
                    <h3 class="text-lg font-bold text-white">Reset Nominees</h3>
                    <p class="text-xs text-gray-400 mt-1">Deletes all nominees, profile pictures, and dependent votes.</p>
                </div>
                <div class="h-11 w-11 rounded-xl bg-orange-500/10 border border-orange-500/20 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-orange-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857"/>
                    </svg>
                </div>
            </div>
            <div class="flex items-center justify-between">
                <div class="text-sm text-gray-400">
                    Currently: <span class="text-white font-mono font-bold">{{ number_format($this->stats['nominations']) }}</span> nominees
                </div>
                <button wire:click="openModal('nominees')"
                        class="px-4 py-2 bg-orange-600 hover:bg-orange-700 text-white text-sm font-bold rounded-lg transition-colors">
                    Reset Nominees
                </button>
            </div>
        </div>

        {{-- Payouts --}}
        <div class="bg-gray-800 rounded-2xl border border-gray-700 p-6 shadow-xl">
            <div class="flex items-start justify-between mb-4">
                <div>
                    <h3 class="text-lg font-bold text-white">Reset Payout Logs</h3>
                    <p class="text-xs text-gray-400 mt-1">Clears all B2C and admin withdrawal records. Nominee balances are untouched.</p>
                </div>
                <div class="h-11 w-11 rounded-xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-purple-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
            </div>
            <div class="flex items-center justify-between">
                <div class="text-sm text-gray-400">
                    Currently: <span class="text-white font-mono font-bold">{{ number_format($this->stats['payouts']) }}</span> payout logs
                </div>
                <button wire:click="openModal('payouts')"
                        class="px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white text-sm font-bold rounded-lg transition-colors">
                    Reset Payouts
                </button>
            </div>
        </div>

        {{-- Clear all --}}
        <div class="bg-gray-800 rounded-2xl border-2 border-red-500/40 p-6 shadow-xl shadow-red-500/5 relative overflow-hidden">
            <div class="absolute top-0 right-0 w-32 h-32 bg-red-500/10 rounded-full blur-3xl -mr-10 -mt-10"></div>
            <div class="flex items-start justify-between mb-4 relative">
                <div>
                    <h3 class="text-lg font-bold text-white">Clear Everything</h3>
                    <p class="text-xs text-gray-400 mt-1">Wipes all votes, transactions, nominees, categories, and resets wallet balances. Fresh start.</p>
                </div>
                <div class="h-11 w-11 rounded-xl bg-red-500/20 border border-red-500/40 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                              d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M1 7h22M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3"/>
                    </svg>
                </div>
            </div>
            <div class="flex items-center justify-between relative">
                <div class="text-xs text-gray-400 space-y-0.5">
                    <div>{{ number_format($this->stats['votes']) }} votes • {{ number_format($this->stats['transactions']) }} transactions</div>
                    <div>{{ number_format($this->stats['nominations']) }} nominees • {{ number_format($this->stats['categories']) }} categories</div>
                </div>
                <button wire:click="openModal('all')"
                        class="px-4 py-2 bg-red-600 hover:bg-red-500 text-white text-sm font-black rounded-lg transition-colors shadow-lg shadow-red-600/30">
                    Clear All
                </button>
            </div>
        </div>
    </div>

    {{-- Password modal --}}
    <div x-data x-show="$wire.showModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-gray-900/90 backdrop-blur-sm" wire:click="closeModal"></div>
        <div class="relative w-full max-w-md bg-gray-800 border border-red-500/30 rounded-2xl shadow-2xl">
            <div class="px-6 py-5 border-b border-gray-700 flex justify-between items-center">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-full bg-red-500/20 border border-red-500/40 flex items-center justify-center">
                        <svg class="w-5 h-5 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-white">Confirm Reset</h3>
                        <p class="text-xs text-red-400">This action cannot be undone.</p>
                    </div>
                </div>
                <button wire:click="closeModal" class="text-gray-400 hover:text-white">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <form wire:submit="execute" class="p-6">
                <div class="mb-5 p-4 rounded-xl bg-gray-900 border border-gray-700">
                    <div class="text-xs text-gray-400 uppercase tracking-wider mb-1">You are about to reset</div>
                    <div class="text-sm font-bold text-white">
                        @switch($resetType)
                            @case('categories') All nomination categories @break
                            @case('nominees') All nominees &amp; their votes @break
                            @case('payouts') All payout transaction logs @break
                            @case('all') Everything (votes, transactions, nominees, categories, wallets) @break
                        @endswitch
                    </div>
                </div>

                <label class="block text-sm font-medium text-gray-300 mb-2">Master Password</label>
                <input type="password" wire:model="password" autofocus
                       placeholder="Enter password to confirm"
                       class="block w-full bg-gray-900 border border-gray-600 rounded-lg text-white px-4 py-3 font-mono tracking-widest focus:ring-2 focus:ring-red-500 focus:border-red-500">
                @if ($errorMessage)
                    <div class="mt-2 text-xs text-red-400 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01"/>
                        </svg>
                        {{ $errorMessage }}
                    </div>
                @endif

                <div class="mt-6 flex gap-3">
                    <button type="button" wire:click="closeModal"
                            class="flex-1 px-4 py-3 bg-gray-700 hover:bg-gray-600 text-white font-bold rounded-xl border border-gray-600">
                        Cancel
                    </button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="execute"
                            class="flex-1 px-4 py-3 bg-red-600 hover:bg-red-500 text-white font-bold rounded-xl shadow-lg shadow-red-600/30 disabled:opacity-60">
                        <span wire:loading.remove wire:target="execute">Confirm Reset</span>
                        <span wire:loading wire:target="execute">Processing…</span>
                    </button>
                </div>

                {{-- ========== NEW: Export & Reset button ========== --}}
                <button type="button" wire:click="exportAndExecute"
                        wire:loading.attr="disabled" wire:target="exportAndExecute"
                        class="w-full mt-3 px-4 py-3 bg-yellow-500 hover:bg-yellow-400 text-gray-900 font-bold rounded-xl shadow-lg shadow-yellow-500/30 disabled:opacity-60">
                    <span wire:loading.remove wire:target="exportAndExecute">Download backup &amp; Reset (recommended)</span>
                    <span wire:loading wire:target="exportAndExecute">Exporting, then resetting…</span>
                </button>
            </form>
        </div>
    </div>
</div>
