import { Component, OnInit, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { Api, messageErreur } from '../core/api';

/** /l/:slug : ouvre la page (avec son passage surligné) ou la collection que désigne le lien court. */
@Component({
  selector: 'babel-lien-court',
  imports: [RouterLink],
  template: `
    @if (erreur()) {
      <div class="carte vide">
        <h2>Ce lien ne mène plus nulle part</h2>
        <p>{{ erreur() }}</p>
        <a routerLink="/" class="bouton">Retour à l'accueil</a>
      </div>
    } @else {
      <p class="doux"><span class="chargement"></span> On suit le lien…</p>
    }
  `,
})
export class LienCourtOuvert implements OnInit {
  private readonly api = inject(Api);
  private readonly router = inject(Router);
  readonly slug = input.required<string>();
  protected readonly erreur = signal<string | null>(null);

  ngOnInit(): void {
    this.api.ouvrirLienCourt(this.slug()).subscribe({
      next: (lien) => {
        const cible = lien.cible;
        if (cible.type === 'adresse') {
          this.router.navigate(['/page', cible.adresse_a_ouvrir ?? cible.adresse], {
            queryParams: { bibliotheque: cible.bibliotheque, passage: lien.passage },
            replaceUrl: true,
          });
        } else if (cible.collection) {
          this.router.navigate(['/bibliotheques', 'ici', 'collections', cible.collection.id], {
            state: { collection: cible.collection },
            replaceUrl: true,
          });
        }
      },
      error: (e) => this.erreur.set(messageErreur(e)),
    });
  }
}
