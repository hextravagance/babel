import { Component, effect, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Api, messageErreur } from '../core/api';
import { abreger, lireAdresse } from '../core/adresse';
import { Collection, PagePopulaire } from '../core/modeles';

/** Une bibliothèque du réseau (ou la nôtre) : ses collections publiques et ses pages populaires. */
@Component({
  selector: 'babel-bibliotheque-distante',
  imports: [RouterLink],
  template: `
    <p class="surtitre"><a routerLink="/reseau">Réseau</a> › bibliothèque</p>
    <h1 class="mono">{{ bibliotheque() }}</h1>

    @if (erreur()) {
      <div class="alerte erreur">{{ erreur() }}</div>
    }

    <div class="grille">
      <section class="carte">
        <h2>Collections publiques</h2>
        <ul class="liste">
          @for (c of collections(); track c.id) {
            <li>
              <a
                class="grandit"
                [routerLink]="['/bibliotheques', bibliotheque(), 'collections', c.id]"
                ><strong>{{ c.nom }}</strong></a
              >
              <span class="faible">{{ c.nombre_pages }} page(s)</span>
            </li>
          } @empty {
            <li class="vide">Aucune collection publique.</li>
          }
        </ul>
      </section>
      <section class="carte">
        <h2>Pages populaires</h2>
        <ol class="liste">
          @for (p of populaires(); track p.adresse) {
            <li>
              <a
                class="grandit mono tronque"
                [routerLink]="['/page', p.adresse]"
                [queryParams]="{ bibliotheque: bibliotheque() }"
                >{{ court(p.adresse) }}</a
              >
              <span class="badge or">{{ p.score }}</span>
            </li>
          } @empty {
            <li class="vide">Aucune page populaire.</li>
          }
        </ol>
      </section>
    </div>
  `,
  styles: `
    .grille {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1rem;
    }
    .grille .carte + .carte {
      margin-top: 0;
    }
    @media (max-width: 860px) {
      .grille {
        grid-template-columns: 1fr;
      }
    }
  `,
})
export class BibliothequeDistante {
  private readonly api = inject(Api);
  readonly bibliotheque = input.required<string>();
  protected readonly collections = signal<Collection[]>([]);
  protected readonly populaires = signal<PagePopulaire[]>([]);
  protected readonly erreur = signal<string | null>(null);

  constructor() {
    effect(() => {
      const b = this.bibliotheque();
      const echec = (e: unknown) => this.erreur.set(messageErreur(e));
      this.api
        .collectionsPubliques(b)
        .subscribe({ next: (r) => this.collections.set(r.elements), error: echec });
      this.api
        .pagesPopulaires(b)
        .subscribe({ next: (r) => this.populaires.set(r.elements), error: echec });
    });
  }

  protected court(adresse: string): string {
    const c = lireAdresse(adresse);
    return c ? `${abreger(c.hexagone)}-w${c.mur}-s${c.etagere}-v${c.volume}:${c.page}` : adresse;
  }
}
