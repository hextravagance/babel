import { Injectable, inject } from '@angular/core';
import Pusher from 'pusher-js';
import { Observable, interval, switchMap, takeWhile } from 'rxjs';
import { Api } from './api';
import { EtatRechercheReseau, ResultatPair, TempsReel } from './modeles';

export interface Suivi {
  /** Un pair a répondu (ou a échoué). */
  resultat: (r: ResultatPair) => void;
  /** Toutes les tâches sont finies. */
  terminee: (bilan: { interroges: number; ont_repondu: number; absents: string[] }) => void;
}

/**
 * V15 : suivre une recherche réseau. Avec Reverb (temps_reel non nul), on s'abonne au canal public
 * `recherche-reseau.{id}` AVANT de lancer la recherche, puis on reçoit `resultat` et `terminee`.
 * Sans Reverb, ou si le WebSocket n'ouvre pas, on interroge l'état toutes les 500 ms.
 */
@Injectable({ providedIn: 'root' })
export class TempsReelRecherche {
  private readonly api = inject(Api);

  /** S'abonne ; la promesse se résout quand l'abonnement est prêt (ou abandonné après 2 s). */
  async abonner(config: TempsReel | null, identifiant: string, suivi: Suivi): Promise<() => void> {
    if (!config) return () => {};

    const pusher = new Pusher(config.cle, {
      wsHost: config.hote,
      wsPort: config.port,
      wssPort: config.port,
      forceTLS: config.tls,
      enabledTransports: ['ws', 'wss'],
      cluster: 'mt1',
      disableStats: true,
    });
    const canal = pusher.subscribe(`recherche-reseau.${identifiant}`);
    canal.bind('resultat', (e: { resultat: ResultatPair }) => suivi.resultat(e.resultat));
    canal.bind('terminee', (e: { interroges: number; ont_repondu: number; absents: string[] }) =>
      suivi.terminee(e),
    );

    const pret = await new Promise<boolean>((resolve) => {
      canal.bind('pusher:subscription_succeeded', () => resolve(true));
      setTimeout(() => resolve(false), 2000);
    });
    if (!pret) {
      pusher.disconnect();
      throw new Error('Temps réel injoignable');
    }

    return () => pusher.disconnect();
  }

  /** Le repli sans WebSocket : l'état de la recherche toutes les 500 ms, jusqu'à « terminee ». */
  interroger(identifiant: string): Observable<EtatRechercheReseau> {
    return interval(500).pipe(
      switchMap(() => this.api.etatRechercheReseau(identifiant)),
      takeWhile((etat) => etat.etat !== 'terminee', true),
    );
  }
}
