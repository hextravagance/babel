/**
 * Les adresses de pages, côté navigateur : les lire (F5, sans les bornes du serveur), trouver la page
 * voisine (F6) et localiser un passage dans une page (F4). Le nom d'un hexagone a jusqu'à 3 004
 * chiffres en base 36 : on le manipule en BigInt.
 */

export interface Coordonnees {
  hexagone: string;
  mur: number;
  etagere: number;
  volume: number;
  page: number | null;
}

export const LIMITES = { murs: 4, etageres: 5, volumes: 32, pages: 410 };

const MOTIF = /^([0-9a-z]+)-w(\d+)-s(\d+)-v(\d+)(?::(\d+))?$/;

export function lireAdresse(adresse: string): Coordonnees | null {
  const m = MOTIF.exec(adresse);
  if (!m) return null;
  return { hexagone: m[1], mur: +m[2], etagere: +m[3], volume: +m[4], page: m[5] ? +m[5] : null };
}

export function ecrireAdresse(c: Coordonnees): string {
  const livre = `${c.hexagone}-w${c.mur}-s${c.etagere}-v${c.volume}`;
  return c.page === null ? livre : `${livre}:${c.page}`;
}

/** Un nom d'hexagone en base 36 vers un entier (BigInt ne lit pas la base 36 tout seul). */
export function base36(nom: string): bigint {
  let n = 0n;
  for (const chiffre of nom) {
    n = n * 36n + BigInt(parseInt(chiffre, 36));
  }
  return n;
}

export type Niveau = 'page' | 'volume' | 'etagere' | 'mur' | 'hexagone';

/**
 * F6 : la voisine d'une page, au niveau voulu (page suivante, volume suivant…). On déborde sur le
 * niveau du dessus : après la page 410 vient la page 1 du volume suivant. Après le dernier hexagone,
 * on revient au premier (« 0 ») : la bibliothèque est circulaire.
 */
export function voisine(
  adresse: string,
  sens: 1 | -1,
  niveau: Niveau,
  dernierHexagone: string,
): string | null {
  const c = lireAdresse(adresse);
  if (!c) return null;
  const page = c.page ?? 1;
  const n = { mur: c.mur, etagere: c.etagere, volume: c.volume, page };
  const hex = { valeur: base36(c.hexagone) };
  const dernier = base36(dernierHexagone);

  const ordre: Array<keyof typeof n> = ['page', 'volume', 'etagere', 'mur'];
  const max: Record<keyof typeof n, number> = {
    page: LIMITES.pages,
    volume: LIMITES.volumes,
    etagere: LIMITES.etageres,
    mur: LIMITES.murs,
  };

  const avancerHexagone = () => {
    hex.valeur += BigInt(sens);
    if (hex.valeur > dernier) hex.valeur = 0n;
    if (hex.valeur < 0n) hex.valeur = dernier;
  };

  if (niveau === 'hexagone') {
    avancerHexagone();
  } else {
    // On avance au niveau demandé, puis on propage la retenue vers le haut.
    let i = ordre.indexOf(niveau);
    let retenue = true;
    while (retenue && i < ordre.length) {
      const cle = ordre[i];
      n[cle] += sens;
      retenue = false;
      if (n[cle] > max[cle]) {
        n[cle] = 1;
        retenue = true;
      } else if (n[cle] < 1) {
        n[cle] = max[cle];
        retenue = true;
      }
      i++;
    }
    if (retenue) avancerHexagone();
  }

  return ecrireAdresse({ hexagone: hex.valeur.toString(36), ...n });
}

/** F3 côté navigateur : minuscules, sans accents, seulement les 29 symboles, une seule espace. */
export function normaliser(texte: string): string {
  return texte
    .toLowerCase()
    .replace(/œ/g, 'oe')
    .replace(/æ/g, 'ae')
    .normalize('NFD')
    .replace(/\p{Mn}+/gu, '')
    .replace(/[^a-z ,.]/g, ' ')
    .replace(/ +/g, ' ')
    .trim();
}

/** F4 : où se trouve un passage dans une page (début et fin), ou null s'il n'y est pas. */
export function localiser(texte: string, passage: string | null): [number, number] | null {
  if (!passage) return null;
  const cherche = normaliser(passage);
  if (cherche === '') return null;
  const debut = texte.indexOf(cherche);
  return debut < 0 ? null : [debut, debut + cherche.length];
}

/** Un nom d'hexagone de 3 000 chiffres ne s'affiche pas en entier : début et fin. */
export function abreger(hexagone: string, garder = 6): string {
  return hexagone.length <= garder * 2 + 1
    ? hexagone
    : `${hexagone.slice(0, garder)}…${hexagone.slice(-garder)}`;
}
