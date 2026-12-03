import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Api, messageErreur } from '../core/api';
import { Bibliotheque } from '../core/modeles';

@Component({
  selector: 'babel-reseau',
  imports: [RouterLink],
  template: `
    <h1>Le réseau Babel</h1>
    <p class="doux">
      Chaque bibliothèque du réseau range toutes les pages possibles avec sa propre clé. Une phrase
      s'y trouve donc partout, mais jamais à la même adresse.
    </p>

    @if (erreur()) {
      <div class="alerte erreur">{{ erreur() }}</div>
    }

    <div class="ligne resume">
      <span class="badge ok"><span class="point"></span> {{ enLigne() }} en ligne</span>
      <span class="badge">{{ bibliotheques().length }} bibliothèque(s) connue(s)</span>
    </div>

    <div class="grille">
      @for (b of bibliotheques(); track b.identifiant) {
        <a
          class="carte bibliotheque"
          [routerLink]="['/bibliotheques', b.identifiant]"
          [class.locale]="b.est_locale"
        >
          <div class="ligne">
            <span
              class="badge"
              [class.ok]="b.etat === 'en_ligne'"
              [class.ko]="b.etat === 'hors_ligne'"
            >
              <span class="point"></span> {{ etats[b.etat] }}
            </span>
            @if (b.est_locale) {
              <span class="badge or">vous êtes ici</span>
            }
            @if (b.cle_changee_le) {
              <span
                class="badge ko"
                title="Ses adresses enregistrées ne désignent plus les mêmes textes"
                >clé changée</span
              >
            }
          </div>
          <h3>{{ b.nom }}</h3>
          <p class="faible mono">{{ b.identifiant }}</p>
          <p class="doux description">{{ b.description || 'Pas de description.' }}</p>
        </a>
      } @empty {
        <p class="vide">Aucune bibliothèque connue. L'annuaire a-t-il été relu ?</p>
      }
    </div>
  `,
  styles: `
    .resume {
      margin: 1rem 0;
    }
    .grille {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 1rem;
    }
    .grille .carte + .carte {
      margin-top: 0;
    }
    .bibliotheque {
      color: var(--texte);
      transition:
        border-color 0.15s,
        transform 0.15s;
    }
    .bibliotheque:hover {
      text-decoration: none;
      border-color: var(--or);
      transform: translateY(-2px);
      color: var(--texte);
    }
    .bibliotheque.locale {
      border-color: rgba(214, 162, 74, 0.4);
    }
    .bibliotheque h3 {
      margin: 0.7rem 0 0.1rem;
    }
    .description {
      font-size: 0.9rem;
      margin: 0.5rem 0 0;
    }
  `,
})
export class Reseau implements OnInit {
  private readonly api = inject(Api);
  protected readonly bibliotheques = signal<Bibliotheque[]>([]);
  protected readonly erreur = signal<string | null>(null);
  protected readonly enLigne = computed(
    () => this.bibliotheques().filter((b) => b.etat === 'en_ligne').length,
  );
  protected readonly etats = {
    en_ligne: 'en ligne',
    hors_ligne: 'hors ligne',
    inconnu: 'inconnue',
  };

  ngOnInit(): void {
    this.api.bibliotheques().subscribe({
      next: (r) =>
        this.bibliotheques.set(
          [...r.elements].sort((a, b) => Number(b.est_locale) - Number(a.est_locale)),
        ),
      error: (e) => this.erreur.set(messageErreur(e)),
    });
  }
}
