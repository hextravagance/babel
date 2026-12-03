import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { messageErreur } from '../core/api';
import { BibliothequeLocale } from '../core/bibliotheque';
import { SessionMembre } from '../core/session';
import { Hexagone } from '../ui/hexagone';

@Component({
  selector: 'babel-inscription',
  imports: [FormsModule, RouterLink, Hexagone],
  template: `
    <div class="boite carte">
      <babel-hexagone [taille]="44" />
      <h1>Créer un compte</h1>

      @if (infos()?.inscriptions_ouvertes === false) {
        <div class="alerte">
          Les inscriptions sont fermées pour le moment dans cette bibliothèque.
        </div>
      } @else {
        <p class="doux">
          Un pseudo, un email et un mot de passe : c'est tout ce que la bibliothèque garde de vous.
        </p>
        @if (erreur()) {
          <div class="alerte erreur">{{ erreur() }}</div>
        }
        <form (ngSubmit)="envoyer()">
          <div class="champ">
            <label for="pseudo">Pseudo (montré avec vos annotations publiques)</label>
            <input
              id="pseudo"
              type="text"
              name="pseudo"
              [(ngModel)]="pseudo"
              [maxlength]="infos()?.limites?.pseudo_max ?? 50"
              required
            />
          </div>
          <div class="champ">
            <label for="email">Email</label>
            <input
              id="email"
              type="email"
              name="email"
              [(ngModel)]="email"
              autocomplete="email"
              required
            />
          </div>
          <div class="champ">
            <label for="mdp"
              >Mot de passe ({{ infos()?.limites?.mot_de_passe_min ?? 8 }} caractères au
              moins)</label
            >
            <input
              id="mdp"
              type="password"
              name="mdp"
              [(ngModel)]="motDePasse"
              autocomplete="new-password"
              required
            />
          </div>
          <button
            type="submit"
            class="bouton principal large"
            [disabled]="envoi() || !pseudo || !email || !motDePasse"
          >
            Créer mon compte
          </button>
        </form>
      }
      <p class="faible bas">Déjà inscrit ? <a routerLink="/connexion">Se connecter</a></p>
    </div>
  `,
  styles: `
    .boite {
      max-width: 440px;
      margin: 2rem auto;
    }
    .large {
      width: 100%;
    }
    .bas {
      margin: 1rem 0 0;
      text-align: center;
    }
  `,
})
export class Inscription {
  private readonly session = inject(SessionMembre);
  private readonly router = inject(Router);
  protected readonly infos = inject(BibliothequeLocale).infos;

  protected pseudo = '';
  protected email = '';
  protected motDePasse = '';
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected envoyer(): void {
    this.envoi.set(true);
    this.erreur.set(null);
    this.session.inscription(this.pseudo, this.email, this.motDePasse).subscribe({
      next: () => this.router.navigateByUrl('/moi'),
      error: (e) => {
        this.erreur.set(messageErreur(e));
        this.envoi.set(false);
      },
    });
  }
}
