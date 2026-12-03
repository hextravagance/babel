import { Component, OnInit, inject, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { Api } from './core/api';
import { BibliothequeLocale } from './core/bibliotheque';
import { SessionMembre } from './core/session';
import { Hexagone } from './ui/hexagone';

@Component({
  selector: 'app-root',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, Hexagone],
  styleUrl: './app.css',
  template: `
    <header class="entete">
      <div class="conteneur entete-ligne">
        <a routerLink="/" class="marque" aria-label="Accueil">
          <babel-hexagone [taille]="30" />
          <span>
            <strong>{{ bibliotheque.infos()?.nom ?? 'Bibliothèque de Babel' }}</strong>
            <small>réseau Babel</small>
          </span>
        </a>

        <nav class="navigation" aria-label="Navigation principale">
          <button type="button" class="bouton discret" (click)="auHasard()" [disabled]="tirage()">
            @if (tirage()) {
              <span class="chargement"></span>
            }
            Au hasard
          </button>
          <a routerLink="/recherche" routerLinkActive="actif" class="bouton discret">Chercher</a>
          <a routerLink="/reseau" routerLinkActive="actif" class="bouton discret">Réseau</a>
          @if (session.connecte()) {
            <a routerLink="/moi" routerLinkActive="actif" class="bouton discret">
              <span class="avatar">{{ initiale() }}</span> Mon espace
            </a>
            <button type="button" class="bouton discret" (click)="deconnexion()">
              Déconnexion
            </button>
          } @else {
            <a routerLink="/connexion" class="bouton discret">Connexion</a>
            <a routerLink="/inscription" class="bouton principal petit">Créer un compte</a>
          }
        </nav>
      </div>
    </header>

    @if (bibliotheque.injoignable()) {
      <div class="conteneur">
        <div class="alerte erreur" style="margin-top: 1rem">
          La bibliothèque ne répond pas : lancez <code>php artisan serve</code> dans le dossier
          Laravel.
        </div>
      </div>
    }

    <main class="conteneur contenu">
      <router-outlet />
    </main>

    <footer class="pied">
      <div class="conteneur ligne">
        <span>
          {{ bibliotheque.infos()?.identifiant ?? '…' }} · contrat
          {{ bibliotheque.infos()?.contrat ?? '1.1' }} · 29 symboles, 3 200 caractères par page
        </span>
        <span class="espace"></span>
        <span class="faible mono" title="Empreinte de la clé de la bibliothèque">
          {{ (bibliotheque.infos()?.empreinte_cle ?? '').slice(0, 16) }}
        </span>
      </div>
    </footer>
  `,
})
export class App implements OnInit {
  protected readonly bibliotheque = inject(BibliothequeLocale);
  protected readonly session = inject(SessionMembre);
  private readonly api = inject(Api);
  private readonly router = inject(Router);
  protected readonly tirage = signal(false);

  ngOnInit(): void {
    this.bibliotheque.charger();
  }

  protected initiale(): string {
    return (this.session.utilisateur()?.pseudo ?? '?').charAt(0).toUpperCase();
  }

  /** F7, V9 : une page au hasard. */
  protected auHasard(): void {
    this.tirage.set(true);
    this.api.hasard().subscribe({
      next: ({ adresse }) => {
        this.tirage.set(false);
        this.router.navigate(['/page', adresse]);
      },
      error: () => this.tirage.set(false),
    });
  }

  protected deconnexion(): void {
    this.session.deconnexion();
    this.router.navigateByUrl('/');
  }
}
