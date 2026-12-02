<?php

use App\Models\Film;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component {
    // Reçu depuis la vue parente : <livewire:critiques :film="$film" />
    public Film $film;

    #[Validate('required|integer|between:1,5')]
    public $note = '';

    #[Validate('required|string|min:10|max:2000')]
    public string $commentaire = '';

    #[Computed]
    public function critiques()
    {
        return $this->film->critiques()->with('user')->latest()->get();
    }

    public function publier(): void
    {
        $donnees = $this->validate();

        $this->film->critiques()->create([
            ...$donnees,
            'user_id' => Auth::id(), // jamais depuis le formulaire
        ]);

        $this->reset('note', 'commentaire');
    }
};
?>

<section class="space-y-4">
    <flux:heading size="lg">Critiques</flux:heading>

    <form wire:submit="publier" class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:select wire:model="note" label="Votre note">
            <flux:select.option value="">Choisir...</flux:select.option>
            @foreach (range(5, 1) as $n)
                <flux:select.option value="{{ $n }}">{{ $n }}/5</flux:select.option>
            @endforeach
        </flux:select>

        <flux:textarea wire:model="commentaire" label="Votre critique" rows="3" />

        <flux:button type="submit" variant="primary">Publier</flux:button>
    </form>

    @forelse ($this->critiques as $critique)
        <div wire:key="critique-{{ $critique->id }}" class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <p class="text-sm font-semibold">{{ $critique->user->name }} · {{ $critique->note }}/5</p>
            <p class="mt-1 text-sm">{{ $critique->commentaire }}</p>
        </div>
    @empty
        <p class="text-sm text-zinc-500">Pas encore de critique. À vous d'ouvrir le bal.</p>
    @endforelse
</section>