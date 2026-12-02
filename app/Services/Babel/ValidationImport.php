<?php

namespace App\Services\Babel;

use App\Support\Babel\Valideur;
use Babel\Moteur\Moteur;

/**
 * Vérifie un fichier d'import contre le schéma ExportCompte (babel-export/v1), en entier, avant
 * de rien importer. Une erreur par problème, `champ` au format `marque_pages[3].adresse`.
 */
final class ValidationImport
{
    private const LIBRARY = '/^[a-z0-9][a-z0-9-]{1,31}$/';

    private const DATE = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    private const MAX_ERREURS = 100;

    /** @var list<array{code: string, champ: string, message: string}> */
    private array $erreurs = [];

    /** @return list<array{code: string, champ: string, message: string}> */
    public function erreurs(mixed $fichier): array
    {
        $this->erreurs = [];

        if (! is_array($fichier) || array_is_list($fichier) && $fichier !== []) {
            return [$this->erreur('format', 'Le fichier doit être un objet JSON.')];
        }

        $this->objet($fichier, '', ['format', 'exporte_le', 'bibliotheque', 'profil', 'marque_pages', 'collections', 'annotations', 'votes', 'recherches', 'liens_courts']);

        if (($fichier['format'] ?? null) !== 'babel-export/v1') {
            $this->ajouter('format', 'Le format doit être babel-export/v1.');
        }
        $this->date($fichier['exporte_le'] ?? null, 'exporte_le');
        $this->bibliotheque($fichier['bibliotheque'] ?? null, 'bibliotheque');

        $profil = $fichier['profil'] ?? null;
        if ($this->estObjet($profil, 'profil')) {
            $this->objet($profil, 'profil.', ['pseudo', 'email', 'cree_le']);
            $this->texte($profil['pseudo'] ?? null, 'profil.pseudo', 1);
            $this->texte($profil['email'] ?? null, 'profil.email', 1);
            $this->date($profil['cree_le'] ?? null, 'profil.cree_le');
        }

        $this->liste($fichier['marque_pages'] ?? null, 'marque_pages', function (array $m, string $c) {
            $this->objet($m, $c.'.', ['bibliotheque', 'adresse', 'titre', 'cree_le']);
            $this->bibliotheque($m['bibliotheque'] ?? null, $c.'.bibliotheque');
            $this->adresse($m['adresse'] ?? null, $c.'.adresse');
            $this->texte($m['titre'] ?? null, $c.'.titre', 0, true);
            $this->date($m['cree_le'] ?? null, $c.'.cree_le');
        });

        $this->liste($fichier['collections'] ?? null, 'collections', function (array $col, string $c) {
            $this->objet($col, $c.'.', ['nom', 'description', 'est_publique', 'pages', 'cree_le']);
            $this->texte($col['nom'] ?? null, $c.'.nom', 1);
            $this->texte($col['description'] ?? null, $c.'.description');
            $this->booleen($col['est_publique'] ?? null, $c.'.est_publique');
            $this->date($col['cree_le'] ?? null, $c.'.cree_le');
            $this->liste($col['pages'] ?? null, $c.'.pages', function (array $p, string $cp) {
                $this->objet($p, $cp.'.', ['position', 'bibliotheque', 'adresse']);
                if (! is_int($p['position'] ?? null) || $p['position'] < 1) {
                    $this->ajouter($cp.'.position', 'La position doit être un entier à partir de 1.');
                }
                $this->bibliotheque($p['bibliotheque'] ?? null, $cp.'.bibliotheque');
                $this->adresse($p['adresse'] ?? null, $cp.'.adresse');
            });
        });

        $this->liste($fichier['annotations'] ?? null, 'annotations', function (array $a, string $c) {
            $this->objet($a, $c.'.', ['bibliotheque', 'adresse', 'contenu', 'est_publique', 'cree_le', 'maj_le']);
            $this->bibliotheque($a['bibliotheque'] ?? null, $c.'.bibliotheque');
            $this->adresse($a['adresse'] ?? null, $c.'.adresse');
            $this->texte($a['contenu'] ?? null, $c.'.contenu', 1, false, 2000);
            $this->booleen($a['est_publique'] ?? null, $c.'.est_publique');
            $this->date($a['cree_le'] ?? null, $c.'.cree_le');
            $this->date($a['maj_le'] ?? null, $c.'.maj_le');
        });

        $this->liste($fichier['votes'] ?? null, 'votes', function (array $v, string $c) {
            $this->objet($v, $c.'.', ['bibliotheque', 'adresse', 'valeur', 'cree_le']);
            $this->bibliotheque($v['bibliotheque'] ?? null, $c.'.bibliotheque');
            $this->adresse($v['adresse'] ?? null, $c.'.adresse');
            if (! in_array($v['valeur'] ?? null, [1, -1], true)) {
                $this->ajouter($c.'.valeur', 'La valeur doit être 1 ou -1.');
            }
            $this->date($v['cree_le'] ?? null, $c.'.cree_le');
        });

        $this->liste($fichier['recherches'] ?? null, 'recherches', function (array $r, string $c) {
            $this->objet($r, $c.'.', ['texte', 'mode', 'portee', 'cree_le']);
            $this->texte($r['texte'] ?? null, $c.'.texte');
            if (! in_array($r['mode'] ?? null, Moteur::MODES, true)) {
                $this->ajouter($c.'.mode', 'Le mode doit être exact, bruit ou page.');
            }
            if (! in_array($r['portee'] ?? null, ['locale', 'reseau'], true)) {
                $this->ajouter($c.'.portee', 'La portée doit être locale ou reseau.');
            }
            $this->date($r['cree_le'] ?? null, $c.'.cree_le');
        });

        $this->liste($fichier['liens_courts'] ?? null, 'liens_courts', function (array $l, string $c) {
            $this->objet($l, $c.'.', ['slug', 'cible', 'passage', 'visites', 'expire_le', 'cree_le']);
            $this->texte($l['slug'] ?? null, $c.'.slug', 1);
            $this->texte($l['passage'] ?? null, $c.'.passage', 0, true);
            if (! is_int($l['visites'] ?? null) || $l['visites'] < 0) {
                $this->ajouter($c.'.visites', 'Les visites doivent former un entier positif ou nul.');
            }
            $this->date($l['expire_le'] ?? null, $c.'.expire_le', true);
            $this->date($l['cree_le'] ?? null, $c.'.cree_le');

            $cible = $l['cible'] ?? null;
            if (! $this->estObjet($cible, $c.'.cible')) {
                return;
            }
            if (($cible['type'] ?? null) === 'adresse') {
                $this->objet($cible, $c.'.cible.', ['type', 'bibliotheque', 'adresse']);
                $this->bibliotheque($cible['bibliotheque'] ?? null, $c.'.cible.bibliotheque');
                $this->adresse($cible['adresse'] ?? null, $c.'.cible.adresse', true);
            } elseif (($cible['type'] ?? null) === 'collection') {
                $this->objet($cible, $c.'.cible.', ['type', 'collection']);
                if (! is_int($cible['collection'] ?? null) || $cible['collection'] < 0) {
                    $this->ajouter($c.'.cible.collection', "L'indice de la collection doit être un entier à partir de 0.");
                }
            } else {
                $this->ajouter($c.'.cible.type', 'Le type de cible doit être adresse ou collection.');
            }
        });

        return $this->erreurs;
    }

    /**
     * @param  array<mixed>  $donnees
     * @param  list<string>  $cles
     */
    private function objet(array $donnees, string $prefixe, array $cles): void
    {
        foreach ($cles as $cle) {
            if (! array_key_exists($cle, $donnees)) {
                $this->ajouter($prefixe.$cle, 'Ce champ est obligatoire.');
            }
        }
        foreach (array_keys($donnees) as $cle) {
            if (! in_array($cle, $cles, true)) {
                $this->ajouter($prefixe.$cle, "Ce champ n'existe pas dans le format.");
            }
        }
    }

    private function estObjet(mixed $valeur, string $champ): bool
    {
        if (is_array($valeur) && ! array_is_list($valeur)) {
            return true;
        }
        $this->ajouter($champ, 'Ce champ doit être un objet.');

        return false;
    }

    /** @param callable(array<mixed>, string): void $element */
    private function liste(mixed $valeur, string $champ, callable $element): void
    {
        if (! is_array($valeur) || ! array_is_list($valeur)) {
            $this->ajouter($champ, 'Ce champ doit être une liste.');

            return;
        }
        foreach ($valeur as $i => $item) {
            if ($this->estObjet($item, "{$champ}[{$i}]")) {
                $element($item, "{$champ}[{$i}]");
            }
        }
    }

    private function texte(mixed $valeur, string $champ, int $min = 0, bool $nullable = false, int $max = 100000): void
    {
        if ($valeur === null && $nullable) {
            return;
        }
        if (! is_string($valeur) || mb_strlen($valeur) < $min || mb_strlen($valeur) > $max) {
            $this->ajouter($champ, 'Ce texte est absent, mal écrit ou hors limites.');
        }
    }

    private function booleen(mixed $valeur, string $champ): void
    {
        if (! is_bool($valeur)) {
            $this->ajouter($champ, 'Ce champ doit être vrai ou faux.');
        }
    }

    private function date(mixed $valeur, string $champ, bool $nullable = false): void
    {
        if ($valeur === null && $nullable) {
            return;
        }
        if (! is_string($valeur) || preg_match(self::DATE, $valeur) !== 1 || strtotime($valeur) === false) {
            $this->ajouter($champ, 'La date doit être au format ISO 8601 avec fuseau.');
        }
    }

    private function bibliotheque(mixed $valeur, string $champ): void
    {
        if (! is_string($valeur) || preg_match(self::LIBRARY, $valeur) !== 1) {
            $this->ajouter($champ, "L'identifiant de bibliothèque est mal écrit.");
        }
    }

    private function adresse(mixed $valeur, string $champ, bool $livreAutorise = false): void
    {
        if (! is_string($valeur)) {
            $this->ajouter($champ, 'Cette adresse est mal écrite.');

            return;
        }
        // F5 : une adresse de page, ou de livre quand la cible le permet (lien court)
        $erreurs = $livreAutorise && ! str_contains($valeur, ':') ? Valideur::livre($valeur) : Valideur::page($valeur);
        if ($erreurs !== []) {
            $this->ajouter($champ, 'Cette adresse est mal écrite.');
        }
    }

    private function ajouter(string $champ, string $message): void
    {
        if (count($this->erreurs) < self::MAX_ERREURS) {
            $this->erreurs[] = $this->erreur($champ, $message);
        }
    }

    /** @return array{code: string, champ: string, message: string} */
    private function erreur(string $champ, string $message): array
    {
        return ['code' => 'ERR_INVALID_IMPORT', 'champ' => $champ, 'message' => $message];
    }
}
