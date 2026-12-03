import { Component, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { messageErreur } from '../core/api';
import { SessionMembre } from '../core/session';
import { Hexagone } from '../ui/hexagone';

@Component({
  selector: 'babel-connexion',
  imports: [FormsModule, RouterLink, Hexagone],
  template: `
    <div class="boite carte">
      <babel-hexagone [taille]="44" />
      <h1>Connexion</h1>
      <p class="doux">Retrouvez vos marque-pages, vos collections et vos annotations.</p>

      @if (erreur()) {
        <div class="alerte erreur">{{ erreur() }}</div>
      }

      <form (ngSubmit)="envoyer()">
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
          <label for="mdp">Mot de passe</label>
          <input
            id="mdp"
            type="password"
            name="mdp"
            [(ngModel)]="motDePasse"
            autocomplete="current-password"
            required
          />
        </div>
        <button
          type="submit"
          class="bouton principal large"
          [disabled]="envoi() || !email || !motDePasse"
        >
          @if (envoi()) {
            <span class="chargement"></span>
          }
          Se connecter
        </button>
      </form>
      <p class="faible bas">
        Pas encore de compte ? <a routerLink="/inscription">Créer un compte</a>
      </p>
    </div>
  `,
  styles: `
    .boite {
      max-width: 420px;
      margin: 2rem auto;
      text-align: left;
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
export class Connexion {
  private readonly session = inject(SessionMembre);
  private readonly router = inject(Router);
  readonly retour = input<string | undefined>();

  protected email = '';
  protected motDePasse = '';
  protected readonly envoi = signal(false);
  protected readonly erreur = signal<string | null>(null);

  protected envoyer(): void {
    this.envoi.set(true);
    this.erreur.set(null);
    this.session.connexion(this.email, this.motDePasse).subscribe({
      next: () =>
        this.router.navigateByUrl(this.retour()?.startsWith('/') ? this.retour()! : '/moi'),
      error: (e) => {
        this.erreur.set(messageErreur(e));
        this.envoi.set(false);
      },
    });
  }
}
