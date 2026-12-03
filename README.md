# La Bibliothèque de Nicolas (`nico-babel`)

Une bibliothèque du réseau **Babel** (R5.06, BUT MMI Béziers) : un serveur Laravel qui donne accès à
toutes les pages possibles de 3 200 caractères grâce au moteur
[`but-mmi-beziers/babel-moteur`](https://github.com/BUT-MMI-Beziers/moteur-bibliotheque-babel),
et qui respecte le **contrat d'API commun** ([`openapi.yaml`](openapi.yaml), version 1.1.0).

Le serveur ouvre deux portes JSON :

| Porte | Préfixe | Pour qui | Routes |
| --- | --- | --- | --- |
| Réseau | `/api/v1` | les autres bibliothèques, l'annuaire, le testeur de conformité | 8 |
| Application | `/api/v1/app` | l'application web du membre (comptes, lecture, recherche, collections…) | 47 |

## Prérequis

- PHP 8.3 ou plus, avec les extensions **gmp** (le moteur en a besoin), **intl**, **mbstring**, **pdo_sqlite**
- Composer 2
- Node.js 22 ou plus (pour les pages du site : connexion, tableau de bord)
- Pour rejoindre le réseau : [ngrok](https://ngrok.com) (ou toute adresse publique en HTTPS)

Vérifier gmp : `php -m` doit lister `gmp`. Sous Windows (Laragon, XAMPP), retirer le `;` devant
`extension=gmp` dans `php.ini` ; sous Ubuntu ou WSL, `sudo apt install php8.3-gmp`.

## Installation

```bash
git clone https://github.com/hextravagance/babel.git
cd babel

composer setup            # composer install, .env, APP_KEY, migrations, npm install et build
php artisan babel:cle     # tire la clé de la bibliothèque (BABEL_KEY) dans .env
php artisan migrate --seed
php artisan babel:verifier
```

`babel:verifier` doit finir par **« Tout est prêt »**.

> **La clé de la bibliothèque (`BABEL_KEY`) fixe le rangement de toutes les pages.** Ne la changez
> jamais une fois des adresses partagées, ne la committez jamais, et sauvegardez-la. Pour réinstaller
> la même bibliothèque, recopiez l'ancienne ligne `BABEL_KEY=…` dans `.env` au lieu de lancer
> `babel:cle`. Seule l'empreinte de la clé se publie (`GET /api/v1/identite`).

Le seeder crée un compte d'administration (`admin@cineclub.test`, mot de passe `password`), cinq
membres de test et une collection publique (le testeur de conformité en exige au moins une).

## Configuration (`.env`)

| Variable | Rôle |
| --- | --- |
| `BABEL_KEY` | Clé de la bibliothèque, créée par `php artisan babel:cle`. Secrète. |
| `BABEL_IDENTIFIANT`, `BABEL_NOM`, `BABEL_DESCRIPTION` | Identité publiée par `GET /api/v1/identite`. L'identifiant est celui donné par l'annuaire. |
| `BABEL_APPLICATION_WEB` | Adresse publique de l'application web, ou vide. |
| `BABEL_JETON_RESEAU` | Jeton commun aux bibliothèques, qui ouvre `GET /api/v1/textes-bannis`. Vide : la route reste fermée. |
| `BABEL_ANNUAIRE` | Adresse de l'annuaire du réseau. |
| `BABEL_SECRET_ANNONCE` | Secret d'annonce donné par l'annuaire (affiché une seule fois). Secret. |
| `BABEL_URL_PUBLIQUE` | Adresse publique de ce serveur (ngrok), sans `/api/v1` ni barre finale. À défaut, `APP_URL`. |
| `BABEL_CA_BUNDLE` | Facultatif. Fichier de certificats racine pour les appels HTTPS sortants, quand PHP n'en a pas (Windows : « cURL error 60 »). |
| `BABEL_INSCRIPTIONS_OUVERTES` | `false` ferme les inscriptions (403 `ERR_REGISTRATION_CLOSED`). |
| `BABEL_DUREE_LIEN_VISITEUR_JOURS` | Durée maximale d'un lien court créé sans compte. |
| `BABEL_QUOTA_PAR_MINUTE` | Requêtes acceptées par minute et par appelant (au moins 60 selon le contrat). |
| `GITHUB_CLIENT_ID`, `GITHUB_CLIENT_SECRET`, `GITHUB_REDIRECT_URI` | Connexion « Continuer avec GitHub » (facultative). |
| `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` | Front qui réutilise la session du site (tuto OAuth). |

Les secrets ne vont que dans `.env`, qui est ignoré par git.

## Lancer la bibliothèque

```bash
php artisan serve                 # le serveur, sur http://localhost:8000
ngrok http 127.0.0.1:8000         # l'adresse publique (à mettre dans BABEL_URL_PUBLIQUE)
php artisan babel:annoncer        # s'annoncer à l'annuaire et relire la liste des pairs
php artisan schedule:work         # relance l'annonce et la vérification des adresses toutes les 5 minutes
php artisan reverb:start          # le temps réel (facultatif), sur le port 8080
```

### Temps réel (Laravel Reverb)

Pendant une recherche sur tout le réseau (V15), chaque résultat de pair est poussé à l'application
web dès qu'il arrive, sur le canal public `recherche-reseau.{identifiant}` : événement `resultat`
pour chaque pair, puis `terminee` avec le bilan (`app/Events/`). Pour l'activer, dans `.env` :
`BROADCAST_CONNECTION=reverb` et les variables `REVERB_*` (une clé et un secret au hasard), puis
`php artisan reverb:start`. `GET /api/v1/app/infos` publie alors `temps_reel` (hôte, port, clé
publique) ; sans Reverb il vaut `null`.

`php artisan babel:marquer` relit chez leur pair les adresses enregistrées pas encore vérifiées
contre les textes bannis appliqués (règle 18 du cahier des charges). Le planificateur la lance seul.

`babel:annoncer` explique chaque refus de l'annuaire (secret faux, URL injoignable, identifiant qui
ne correspond pas…). `php artisan babel:annoncer --pairs` relit seulement la liste des pairs.

Utilisez `127.0.0.1:8000` avec ngrok : `artisan serve` n'écoute qu'en IPv4. L'agent ngrok doit tourner
sur la même machine que le serveur : seul le proxy local (`127.0.0.1`, `::1`) est cru sur
`X-Forwarded-For`, pour que la limite de débit s'applique au vrai appelant sans qu'on puisse inventer son adresse.

## Le front Angular (`front/`)

Le site des lecteurs est une application Angular (standalone, signaux, sans zone.js) qui ne parle
qu'à la porte application `/api/v1/app` du contrat.

```bash
php artisan serve                 # l'API, sur http://127.0.0.1:8000
npm --prefix front install        # une fois
npm --prefix front start          # le front, sur http://localhost:4200
npm --prefix front run build      # la version de production, dans front/dist/front
```

En développement, `front/proxy.conf.json` renvoie `/api` vers `127.0.0.1:8000` : pas de CORS à
régler. Le jeton Sanctum du membre est gardé dans le `localStorage` et envoyé en `Bearer`.

| Écran | Route | Fonctions |
| --- | --- | --- |
| Accueil | `/` | page au hasard (F7), recherche rapide, pages populaires |
| Chercher | `/recherche` | exact, bruit, page (F2), ici ou sur tout le réseau |
| Lecteur | `/page/:adresse` | 80 colonnes, passage surligné (F4), voisines au clavier (F6), votes, marque-pages, collections, annotations, lien court |
| Lien court | `/l/:slug` | ouvre la page ou la collection désignée |
| Réseau | `/reseau`, `/bibliotheques/:id` | pairs connus, leurs collections publiques |
| Mon espace | `/moi` | marque-pages, collections, annotations, historique, liens courts |

La recherche réseau suit les résultats en temps réel par Reverb (`temps_reel` de `/app/infos`) et
repasse en interrogation toutes les 500 ms si le canal ne répond pas.

## Tests et qualité

```bash
composer ci:check   # Pint (style), PHPStan niveau 7, puis tous les tests
php artisan test    # les tests seuls
```

La CI GitHub lance `composer ci:check` à chaque push.

- **`tests/Feature/Api/ContratTest.php`** lit `openapi.yaml` : il vérifie que les routes `/api/v1`
  sont exactement les 55 opérations du contrat, appelle chacune pour de vrai (succès et erreurs) et
  confronte chaque réponse au schéma prévu pour son statut. Le vérificateur est dans
  `tests/Support/Contrat.php`.
- **`ReseauTest`** compare les textes et les adresses aux exemples du contrat (clé de test A).
- **`tests/Unit/ValideurTest.php`** confronte F5 `valider` au moteur sur des cas limites et sur
  3 000 adresses tirées au hasard.
- **`tests/Unit/HasardTest.php`** tire 10 000 pages au hasard (F7) : murs, étagères, volumes et
  pages à parts égales (khi-deux), nom d'hexagone de 3 004 caractères environ 79 % du temps, de
  3 003 environ 20 %, plus court moins de 1 % (calcul exact : 79,02 %, 20,40 %, 0,58 %). Les seuils
  ne laissent qu'une fausse alerte sur un million. Environ 8 secondes ; `--exclude-group=statistique` les saute.
- Les autres tests couvrent la porte application, l'annuaire, la connexion GitHub et le front.

Des collections [Bruno](https://www.usebruno.com) sont dans `bruno/` (porte réseau et porte application).

## Organisation du code

| Fonction | Où |
| --- | --- |
| F1 lire, F2 chercher, F8 empreinte | le moteur (`Babel\Moteur\Moteur`), injecté |
| F3 normaliser | `app/Services/Babel/Normalisateur.php` |
| F5 valider | `app/Support/Babel/Valideur.php` |
| F7 tirer au hasard | `app/Services/Babel/Hasard.php` (3 200 symboles au hasard, puis `chercher` en mode page) ; `php artisan babel:hasard` tire 10 000 pages et montre leur répartition |
| Modèle de données (MLD du livrable 3) | `database/migrations/2026_12_02_13*` et `14*`, `app/Models/` : chaque page désignée passe par `Adresse` (une ligne par adresse et par bibliothèque, la nôtre comprise) |
| Marquage des textes bannis (règle 18) | `app/Services/Babel/MarquageTextesBannis.php`, commande `babel:marquer` |
| Statistiques du jour (règle 21) | `ActiviteJour::compter()`, appelé à chaque page lue et à chaque recherche |
| Porte réseau | `app/Http/Controllers/Api/V1/Reseau/` |
| Porte application | `app/Http/Controllers/Api/V1/Application/` |
| Forme des erreurs du contrat | `app/Exceptions/ErreurApi.php` et `bootstrap/app.php` |
| Appels vers les pairs (2 s, hors ligne au 3ᵉ échec) | `app/Services/Babel/PairClient.php` |
| Recherche réseau (une tâche par pair, après la réponse) | `app/Jobs/InterrogerPair.php` |
| Textes bannis | `app/Services/Babel/FiltreTextesBannis.php` |
| Annuaire | `app/Services/Babel/Annuaire.php`, commande `babel:annoncer` |
| Propriété des ressources du membre | `app/Policies/` (la ressource d'un autre répond 404) |
| Back-office | `app/Filament/`, `app/Services/Babel/Moderation.php`, `ReleveTextesBannis.php` |
| Import / export (`babel-export/v1`) | `DonneesController`, `ValidationImport`, `ConvertirAdresses` |

## Back-office

`/admin` (Filament), réservé aux comptes de rôle `admin` (`admin@cineclub.test` après le seeder) :

| Écran | Ce qu'on y fait |
| --- | --- |
| Comptes (A2, A3) | Suspendre un membre (il ne se connecte plus, ses sessions sont fermées), le rétablir, ou supprimer son compte (ses données partent avec lui, ses signalements restent sans auteur). Promouvoir un membre administrateur, ou retirer ses droits à un autre administrateur (jamais à soi-même ni au dernier) |
| Signalements (A4) | Masquer le contenu signalé (annotation, collection, lien court), le rétablir, ou rejeter le signalement |
| Textes bannis (A6, A7) | Bannir un texte (normalisé, publié au réseau), le lever ; relever les textes bannis des pairs, puis décider de les appliquer |
| Réseau (A9) | Les pairs connus : état, échecs de suite, dernier contact, empreinte de la clé (et date de son changement), adresses retenues ; sonder un pair (`GET /identite`), relire l'annuaire. Un widget résume le réseau sur le tableau de bord |
| Réglages (A8) | Nom, description, adresse de l'application web, inscriptions ouvertes ou fermées, durée des liens courts des visiteurs |

Les réglages enregistrés ici l'emportent sur `.env`.

Le tableau de bord montre les statistiques (A11, `app/Services/Babel/Statistiques.php`) : comptes,
membres actifs (qui se sont servis de leur compte en 30 jours), pages lues et recherches du jour avec
la courbe des 30 derniers jours (compteurs `activite_jour`), signalements à traiter, et les pages les
plus partagées (liens courts visibles et collections publiques).

## Limites connues

- Le temps réel ne marche que si `php artisan reverb:start` tourne et que le navigateur atteint
  `REVERB_HOST:REVERB_PORT`. Sinon la recherche réseau aboutit quand même (l'envoi raté est
  seulement journalisé) et l'application web lit l'état sur `GET /api/v1/app/recherches-reseau/{identifiant}`.
- La connexion GitHub et `GET /api/user` (session du site) viennent du tuto OAuth et sont hors du
  contrat Babel.
