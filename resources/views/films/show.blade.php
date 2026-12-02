<x-layouts::app :title="$film->titre">
    <div class="max-w-3xl space-y-6">
        <div class="flex gap-6">
            @if ($film->affiche)
                <img src="{{ asset('storage/' . $film->affiche) }}" alt="Affiche de {{ $film->titre }}"
                    class="w-40 rounded-lg">
            @endif
            <div class="space-y-2">
                <flux:heading size="xl" level="1">{{ $film->titre }}</flux:heading>
                <p class="text-zinc-500">{{ $film->annee }} · {{ $film->duree }} min ·
                    {{ $film->genres->pluck('nom')->join(', ') }}</p>
                <p>{{ $film->synopsis }}</p>
            </div>
        </div>

        <livewire:critiques :film="$film" />

        <a href="{{ route('films.index') }}" class="text-sm underline">Retour à la liste</a>
    </div>
</x-layouts::app>