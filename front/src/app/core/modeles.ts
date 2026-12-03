/** Les formes des réponses de la porte application (`/api/v1/app`), d'après openapi.yaml 1.1.0. */

export type Mode = 'exact' | 'bruit' | 'page';

export interface TempsReel {
  protocole: 'pusher';
  cle: string;
  hote: string;
  port: number;
  tls: boolean;
}

export interface Infos {
  identifiant: string;
  nom: string;
  description: string;
  empreinte_cle: string;
  contrat: string;
  application_web: string | null;
  inscriptions_ouvertes: boolean;
  constantes: {
    alphabet: string;
    longueur_page: number;
    murs: number;
    etageres: number;
    volumes: number;
    pages: number;
    longueur_max_hexagone: number;
    dernier_hexagone: string;
  };
  limites: {
    annotation_max: number;
    motif_signalement_max: number;
    nom_collection_max: number;
    description_collection_max: number;
    pseudo_max: number;
    mot_de_passe_min: number;
    duree_lien_visiteur_jours: number;
  };
  reseau: { delai_pair_ms: number };
  temps_reel: TempsReel | null;
}

export interface Utilisateur {
  id: string;
  pseudo: string;
  email: string;
  role: 'membre' | 'admin';
  cree_le: string;
}

export interface Session {
  jeton: string;
  type: string;
  utilisateur: Utilisateur;
}

export interface Annotation {
  id: string;
  bibliotheque: string;
  adresse: string;
  contenu: string;
  est_publique: boolean;
  masquee: boolean;
  a_convertir: boolean;
  auteur: { pseudo: string };
  est_a_moi: boolean;
  cree_le: string;
  maj_le: string;
}

export interface Page {
  bibliotheque: string;
  adresse: string;
  adresse_livre: string;
  texte: string;
  score: number;
  mon_vote: number | null;
  marque_page: { id: string; titre: string | null } | null;
  annotations: Annotation[];
}

export interface ResultatRecherche {
  bibliotheque: string;
  texte_normalise: string;
  mode: Mode;
  adresse: string;
}

export interface RechercheReseauLancee {
  identifiant: string;
  texte_normalise: string;
  mode: Mode;
  locale: { bibliotheque: string; adresse: string };
  interroges: string[];
  absents: string[];
  delai_pair_ms: number;
  canal: string;
}

export interface ResultatPair {
  bibliotheque: string;
  statut: 'trouve' | 'sans_reponse' | 'occupe';
  adresse: string | null;
  texte_normalise: string | null;
  recu_le: string;
}

export interface EtatRechercheReseau {
  identifiant: string;
  etat: 'en_cours' | 'terminee';
  interroges: string[];
  absents: string[];
  resultats: ResultatPair[];
}

export interface Liste<T> {
  lot: number;
  taille: number;
  total: number;
  elements: T[];
}

export interface MarquePage {
  id: string;
  bibliotheque: string;
  adresse: string;
  titre: string | null;
  a_convertir: boolean;
  cree_le: string;
}

export interface PageDeCollection {
  position: number;
  bibliotheque: string;
  adresse: string;
  masquee: boolean;
  a_convertir: boolean;
}

export interface Collection {
  id: string;
  nom: string;
  description: string;
  est_publique: boolean;
  masquee: boolean;
  nombre_pages: number;
  cree_le: string;
  maj_le: string;
  pages?: PageDeCollection[];
}

export interface LienCourt {
  slug: string;
  cible:
    | {
        type: 'adresse';
        bibliotheque: string;
        adresse: string;
        niveau: 'page' | 'livre';
        adresse_a_ouvrir?: string;
      }
    | { type: 'collection'; id?: string; collection?: Collection };
  passage: string | null;
  visites?: number;
  expire_le: string | null;
  cree_le?: string;
}

export interface Bibliotheque {
  identifiant: string;
  nom: string;
  description: string;
  est_locale: boolean;
  etat: 'en_ligne' | 'hors_ligne' | 'inconnu';
  dernier_contact_le: string | null;
  cle_changee_le: string | null;
  application_web: string | null;
}

export interface PagePopulaire {
  bibliotheque: string;
  adresse: string;
  score: number;
}

export interface RecherchePassee {
  id: string;
  texte: string;
  mode: Mode;
  portee: 'locale' | 'reseau';
  cree_le: string;
}
