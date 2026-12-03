import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import {
  Annotation,
  Bibliotheque,
  Collection,
  EtatRechercheReseau,
  Infos,
  LienCourt,
  Liste,
  MarquePage,
  Mode,
  Page,
  PagePopulaire,
  RechercheReseauLancee,
  RecherchePassee,
  ResultatRecherche,
  Session,
  Utilisateur,
} from './modeles';

/** La porte application de la bibliothèque. En développement, `ng serve` la relaie vers Laravel (proxy.conf.json). */
export const BASE_API = '/api/v1/app';

/** Le message lisible d'une erreur du contrat : `{"erreurs": [{"code", "champ", "message"}]}`. */
export function messageErreur(e: unknown): string {
  if (e instanceof HttpErrorResponse) {
    const erreurs = e.error?.erreurs;
    if (Array.isArray(erreurs) && erreurs.length > 0) {
      return erreurs.map((x: { message: string }) => x.message).join(' ');
    }
    if (e.status === 0) return 'La bibliothèque ne répond pas. Le serveur Laravel tourne-t-il ?';
    return `Erreur ${e.status}`;
  }
  return 'Une erreur inattendue est survenue.';
}

function avecBibliotheque(bibliotheque?: string | null): HttpParams {
  return bibliotheque ? new HttpParams().set('bibliotheque', bibliotheque) : new HttpParams();
}

@Injectable({ providedIn: 'root' })
export class Api {
  private readonly http = inject(HttpClient);

  // ---- Bibliothèque et réseau
  infos(): Observable<Infos> {
    return this.http.get<Infos>(`${BASE_API}/infos`);
  }
  bibliotheques(): Observable<{ elements: Bibliotheque[] }> {
    return this.http.get<{ elements: Bibliotheque[] }>(`${BASE_API}/bibliotheques`);
  }
  pagesPopulaires(bibliotheque: string): Observable<{ elements: PagePopulaire[] }> {
    return this.http.get<{ elements: PagePopulaire[] }>(
      `${BASE_API}/bibliotheques/${bibliotheque}/pages-populaires`,
      { params: { taille: 8 } },
    );
  }
  collectionsPubliques(bibliotheque: string): Observable<Liste<Collection>> {
    return this.http.get<Liste<Collection>>(
      `${BASE_API}/bibliotheques/${bibliotheque}/collections`,
    );
  }
  collectionPublique(bibliotheque: string, id: string): Observable<Collection> {
    return this.http.get<Collection>(`${BASE_API}/bibliotheques/${bibliotheque}/collections/${id}`);
  }

  // ---- Lecture
  hasard(): Observable<{ bibliotheque: string; adresse: string }> {
    return this.http.get<{ bibliotheque: string; adresse: string }>(`${BASE_API}/hasard`);
  }
  page(adresse: string, bibliotheque?: string | null): Observable<Page> {
    return this.http.get<Page>(`${BASE_API}/pages/${adresse}`, {
      params: avecBibliotheque(bibliotheque),
    });
  }
  voter(adresse: string, valeur: 1 | -1, bibliotheque?: string | null): Observable<unknown> {
    return this.http.put(
      `${BASE_API}/pages/${adresse}/vote`,
      { valeur },
      { params: avecBibliotheque(bibliotheque) },
    );
  }
  retirerVote(adresse: string, bibliotheque?: string | null): Observable<unknown> {
    return this.http.delete(`${BASE_API}/pages/${adresse}/vote`, {
      params: avecBibliotheque(bibliotheque),
    });
  }

  // ---- Recherche
  chercher(texte: string, mode: Mode): Observable<ResultatRecherche> {
    return this.http.post<ResultatRecherche>(`${BASE_API}/recherches`, { texte, mode });
  }
  lancerRechercheReseau(
    identifiant: string,
    texte: string,
    mode: Mode,
  ): Observable<RechercheReseauLancee> {
    return this.http.post<RechercheReseauLancee>(`${BASE_API}/recherches-reseau`, {
      identifiant,
      texte,
      mode,
    });
  }
  etatRechercheReseau(identifiant: string): Observable<EtatRechercheReseau> {
    return this.http.get<EtatRechercheReseau>(`${BASE_API}/recherches-reseau/${identifiant}`);
  }

  // ---- Liens courts
  creerLienCourt(
    bibliotheque: string,
    adresse: string,
    passage: string | null,
  ): Observable<LienCourt> {
    return this.http.post<LienCourt>(`${BASE_API}/liens-courts`, {
      cible: { type: 'adresse', bibliotheque, adresse },
      passage,
    });
  }
  creerLienCollection(id: string): Observable<LienCourt> {
    return this.http.post<LienCourt>(`${BASE_API}/liens-courts`, {
      cible: { type: 'collection', id },
    });
  }
  ouvrirLienCourt(slug: string): Observable<LienCourt> {
    return this.http.get<LienCourt>(`${BASE_API}/liens-courts/${slug}`);
  }
  mesLiensCourts(): Observable<Liste<LienCourt>> {
    return this.http.get<Liste<LienCourt>>(`${BASE_API}/moi/liens-courts`);
  }
  supprimerLienCourt(slug: string): Observable<unknown> {
    return this.http.delete(`${BASE_API}/moi/liens-courts/${slug}`);
  }

  // ---- Compte
  inscription(pseudo: string, email: string, mot_de_passe: string): Observable<Session> {
    return this.http.post<Session>(`${BASE_API}/auth/inscription`, { pseudo, email, mot_de_passe });
  }
  connexion(email: string, mot_de_passe: string): Observable<Session> {
    return this.http.post<Session>(`${BASE_API}/auth/connexion`, { email, mot_de_passe });
  }
  deconnexion(): Observable<unknown> {
    return this.http.post(`${BASE_API}/auth/deconnexion`, {});
  }
  moi(): Observable<Utilisateur> {
    return this.http.get<Utilisateur>(`${BASE_API}/moi`);
  }

  // ---- Marque-pages
  marquePages(): Observable<Liste<MarquePage>> {
    return this.http.get<Liste<MarquePage>>(`${BASE_API}/moi/marque-pages`, {
      params: { taille: 50 },
    });
  }
  garder(bibliotheque: string, adresse: string, titre: string | null): Observable<MarquePage> {
    return this.http.post<MarquePage>(`${BASE_API}/moi/marque-pages`, {
      bibliotheque,
      adresse,
      titre,
    });
  }
  retirerMarquePage(id: string): Observable<unknown> {
    return this.http.delete(`${BASE_API}/moi/marque-pages/${id}`);
  }

  // ---- Collections
  mesCollections(): Observable<Liste<Collection>> {
    return this.http.get<Liste<Collection>>(`${BASE_API}/moi/collections`, {
      params: { taille: 50 },
    });
  }
  maCollection(id: string): Observable<Collection> {
    return this.http.get<Collection>(`${BASE_API}/moi/collections/${id}`);
  }
  creerCollection(nom: string, description: string, est_publique: boolean): Observable<Collection> {
    return this.http.post<Collection>(`${BASE_API}/moi/collections`, {
      nom,
      description,
      est_publique,
    });
  }
  modifierCollection(
    id: string,
    champs: Partial<Pick<Collection, 'nom' | 'description' | 'est_publique'>>,
  ): Observable<Collection> {
    return this.http.patch<Collection>(`${BASE_API}/moi/collections/${id}`, champs);
  }
  supprimerCollection(id: string): Observable<unknown> {
    return this.http.delete(`${BASE_API}/moi/collections/${id}`);
  }
  rangerPage(id: string, bibliotheque: string, adresse: string): Observable<unknown> {
    return this.http.post(`${BASE_API}/moi/collections/${id}/pages`, { bibliotheque, adresse });
  }
  retirerPage(id: string, position: number): Observable<unknown> {
    return this.http.delete(`${BASE_API}/moi/collections/${id}/pages/${position}`);
  }

  // ---- Annotations et signalements
  mesAnnotations(): Observable<Liste<Annotation>> {
    return this.http.get<Liste<Annotation>>(`${BASE_API}/moi/annotations`, {
      params: { taille: 50 },
    });
  }
  annoter(
    bibliotheque: string,
    adresse: string,
    contenu: string,
    est_publique: boolean,
  ): Observable<Annotation> {
    return this.http.post<Annotation>(`${BASE_API}/moi/annotations`, {
      bibliotheque,
      adresse,
      contenu,
      est_publique,
    });
  }
  supprimerAnnotation(id: string): Observable<unknown> {
    return this.http.delete(`${BASE_API}/moi/annotations/${id}`);
  }
  signalerAnnotation(id: string, motif: string): Observable<unknown> {
    return this.http.post(`${BASE_API}/signalements`, { cible: { type: 'annotation', id }, motif });
  }

  // ---- Historique
  mesRecherches(): Observable<Liste<RecherchePassee>> {
    return this.http.get<Liste<RecherchePassee>>(`${BASE_API}/moi/recherches`, {
      params: { taille: 50 },
    });
  }
  viderRecherches(): Observable<unknown> {
    return this.http.delete(`${BASE_API}/moi/recherches`);
  }
}
