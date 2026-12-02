<?php

use App\Models\Film;
use App\Models\Genre;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Films')] class extends Component
{
    use WithPagination;

    // Synchronisées avec l'URL : /films?recherche=dune&genre=drame
    #[Url]
    public string $recherche = '';

    #[Url]
    public string $genre = '';

    // Quand un filtre change, on revient à la page 1
    public function updatedRecherche(): void
    {
        $this->resetPage();
    }

    public function updatedGenre(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function genres()
    {
        return Genre::orderBy('nom')->get();
    }

    #[Computed]
    public function films()
    {
        return Film::query()
            ->where('publie', true)
            ->when($this->recherche, fn ($requete) => $requete->where('titre', 'like', "%{$this->recherche}%"))
            ->when($this->genre, fn ($requete) => $requete->whereHas('genres', fn ($g) => $g->where('slug', $this->genre)))
            ->with('genres')
            ->withAvg('critiques', 'note')
            ->orderBy('titre')
            ->paginate(12);
    }
};
?>

<div class="space-y-6">
    <flux:heading size="xl" level="1">Les films du ciné-club</flux:heading>

    <div class="flex flex-wrap gap-4">
        <flux:input wire:model.live.debounce.300ms="recherche" icon="magnifying-glass" placeholder="Rechercher un titre..." class="max-w-sm" />

        <flux:select wire:model.live="genre" class="max-w-xs">
            <flux:select.option value="">Tous les genres</flux:select.option>
            @foreach ($this->genres as $g)
                <flux:select.option value="{{ $g->slug }}">{{ $g->nom }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        @forelse ($this->films as $film)
            <a wire:key="film-{{ $film->id }}" href="{{ route('films.show', $film) }}" wire:navigate
               class="block rounded-xl border border-zinc-200 p-4 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-900">
                <h2 class="font-semibold">{{ $film->titre }}</h2>
                <p class="text-sm text-zinc-500">
                    {{ $film->annee }} · {{ $film->duree }} min
                    @if ($film->critiques_avg_note)
                        · {{ number_format($film->critiques_avg_note, 1, ',') }}/5
                    @endif
                </p>
                <p class="mt-2 text-xs text-zinc-500">{{ $film->genres->pluck('nom')->join(', ') }}</p>
            </a>
        @empty
            <p class="text-zinc-500">Aucun film ne correspond.</p>
        @endforelse
    </div>

    {{ $this->films->links() }}
</div>
