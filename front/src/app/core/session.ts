import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, tap, throwError } from 'rxjs';
import { Api } from './api';
import { Session, Utilisateur } from './modeles';

const CLE_JETON = 'babel.jeton';
const CLE_UTILISATEUR = 'babel.utilisateur';

/** Le membre connecté : son jeton Sanctum (Bearer) et son profil, gardés dans le navigateur. */
@Injectable({ providedIn: 'root' })
export class SessionMembre {
  private readonly api = inject(Api);

  readonly jeton = signal<string | null>(localStorage.getItem(CLE_JETON));
  readonly utilisateur = signal<Utilisateur | null>(lire(localStorage.getItem(CLE_UTILISATEUR)));
  readonly connecte = computed(() => this.jeton() !== null);

  connexion(email: string, motDePasse: string): Observable<Session> {
    return this.api.connexion(email, motDePasse).pipe(tap((s) => this.ouvrir(s)));
  }

  inscription(pseudo: string, email: string, motDePasse: string): Observable<Session> {
    return this.api.inscription(pseudo, email, motDePasse).pipe(tap((s) => this.ouvrir(s)));
  }

  deconnexion(): void {
    this.api
      .deconnexion()
      .pipe(catchError(() => []))
      .subscribe();
    this.oublier();
  }

  /** Le jeton n'est plus valable (compte suspendu, supprimé, jeton révoqué) : on l'oublie. */
  oublier(): void {
    localStorage.removeItem(CLE_JETON);
    localStorage.removeItem(CLE_UTILISATEUR);
    this.jeton.set(null);
    this.utilisateur.set(null);
  }

  private ouvrir(session: Session): void {
    localStorage.setItem(CLE_JETON, session.jeton);
    localStorage.setItem(CLE_UTILISATEUR, JSON.stringify(session.utilisateur));
    this.jeton.set(session.jeton);
    this.utilisateur.set(session.utilisateur);
  }
}

function lire(json: string | null): Utilisateur | null {
  try {
    return json ? (JSON.parse(json) as Utilisateur) : null;
  } catch {
    return null;
  }
}

/** Ajoute le jeton à chaque appel de l'API ; un 401 ferme la session. */
export const jetonInterceptor: HttpInterceptorFn = (requete, suivant) => {
  const session = inject(SessionMembre);
  const jeton = session.jeton();
  const avecJeton = jeton
    ? requete.clone({ setHeaders: { Authorization: `Bearer ${jeton}` } })
    : requete;

  return suivant(avecJeton).pipe(
    catchError((e: unknown) => {
      if (e instanceof HttpErrorResponse && e.status === 401 && jeton) {
        session.oublier();
      }
      return throwError(() => e);
    }),
  );
};
