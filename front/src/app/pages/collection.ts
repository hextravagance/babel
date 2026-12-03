import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Api, messageErreur } from '../core/api';
import { BibliothequeLocale } from '../core/bibliotheque';
import { abreger, lireAdresse } from '../core/adresse';
import { Collection } from '../core/modeles';

/**
 * Une collection : la mienne (/moi/collections/:id, modifiable) ou la collection publique d'une
 * bibliothèque (/bibliotheques/:bibliotheque/collections/:id, en lecture).
 */
@Component({
  selector: 'babel-collection',
  imports: [FormsModule, RouterLink],
  template: `
    @if (erreur()) {
      <div class="alerte erreur">{{ erreur() }}</div>
    }
    @if (collection(); as c) {
      <div class="ligne tete">
        <div class="grandit">
          <p class="surtitre">
            Collection {{ c.est_publique ? 'publique' : 'privée' }}
            @if (bibliotheque()) {
              · {{ bibliothequeAffichee() }}
            }
          </p>
          <h1>{{ c.nom }}</h1>
          @if (c.description) {
            <p class="doux">{{ c.description }}</p>
          }
        </div>
        @if (aMoi()) {
          <label class="case"
            ><input type="checkbox" [ngModel]="c.est_publique" (ngModelChange)="publier($event)" />
            publique</label
          >
          @if (c.est_publique) {
            <button type="button" class="bouton" (click)="partager()">Lien court</button>
          }
          <button type="button" class="bouton danger" (click)="supprimer()">Supprimer</button>
        }
      </div>
      @if (lien()) {
        <div class="alerte succes">
          Lien court : <code>{{ lien() }}</code>
        </div>
      }
      @if (c.masquee) {
        <div class="alerte erreur">
          Cette collection a été masquée par la modération : elle n'est plus visible des autres.
        </div>
      }

      <section class="carte">
        <ol class="liste">
          @for (p of c.pages ?? []; track p.position) {
            <li>
              <span class="rang">{{ p.position }}</span>
              <a
                class="grandit mono tronque"
                [routerLink]="['/page', p.adresse]"
                [queryParams]="{ bibliotheque: p.bibliotheque }"
                >{{ court(p.adresse) }}</a
              >
              <span class="faible">{{ p.bibliotheque }}</span>
              @if (p.masquee) {
                <span class="badge ko">texte banni</span>
              }
              @if (aMoi()) {
                <button
                  type="button"
                  class="bouton discret petit danger"
                  (click)="retirer(p.position)"
                >
                  Retirer
                </button>
              }
            </li>
          } @empty {
            <li class="vide">Cette collection est vide. Rangez-y des pages depuis le lecteur.</li>
          }
        </ol>
      </section>
    } @else if (!erreur()) {
      <p class="doux"><span class="chargement"></span> Chargement…</p>
    }
  `,
  styles: `
    .tete {
      align-items: flex-end;
      margin-bottom: 1rem;
    }
    .rang {
      width: 2rem;
      color: var(--texte-faible);
      font-family: var(--serif);
    }
  `,
})
export class CollectionPage {
  private readonly api = inject(Api);
  private readonly router = inject(Router);
  private readonly locale = inject(BibliothequeLocale);

  readonly id = input.required<string>();
  readonly bibliotheque = input<string | undefined>();

  protected readonly collection = signal<Collection | null>(null);
  protected readonly erreur = signal<string | null>(null);
  protected readonly lien = signal<string | null>(null);
  protected readonly aMoi = computed(() => !this.bibliotheque());
  protected readonly bibliothequeAffichee = computed(() =>
    this.bibliotheque() === 'ici' ? this.locale.infos()?.identifiant : this.bibliotheque(),
  );

  constructor() {
    effect(() => this.charger(this.id(), this.bibliothequeAffichee()));
  }

  private charger(id: string, bibliotheque: string | undefined): void {
    if (this.bibliotheque() && !bibliotheque) return; // « ici » attend les infos
    const appel = bibliotheque
      ? this.api.collectionPublique(bibliotheque, id)
      : this.api.maCollection(id);
    appel.subscribe({
      next: (c) => this.collection.set(c),
      error: (e) => this.erreur.set(messageErreur(e)),
    });
  }

  private recharger(): void {
    this.charger(this.id(), this.bibliothequeAffichee());
  }

  protected publier(publique: boolean): void {
    this.api.modifierCollection(this.id(), { est_publique: publique }).subscribe({
      next: () => this.recharger(),
      error: (e) => this.erreur.set(messageErreur(e)),
    });
  }

  protected retirer(position: number): void {
    this.api.retirerPage(this.id(), position).subscribe(() => this.recharger());
  }

  protected partager(): void {
    this.api.creerLienCollection(this.id()).subscribe({
      next: (l) => this.lien.set(`${location.origin}/l/${l.slug}`),
      error: (e) => this.erreur.set(messageErreur(e)),
    });
  }

  protected supprimer(): void {
    if (!confirm('Supprimer cette collection ? Les pages restent dans la bibliothèque.')) return;
    this.api.supprimerCollection(this.id()).subscribe(() => this.router.navigateByUrl('/moi'));
  }

  protected court(adresse: string): string {
    const c = lireAdresse(adresse);
    return c ? `${abreger(c.hexagone)}-w${c.mur}-s${c.etagere}-v${c.volume}:${c.page}` : adresse;
  }
}
