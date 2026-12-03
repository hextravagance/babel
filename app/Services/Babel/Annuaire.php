<?php

namespace App\Services\Babel;

use App\Models\Bibliotheque;
use App\Support\Babel\Tls;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Les échanges avec l'annuaire du réseau : s'annoncer (POST /annonce) et relire la liste des pairs
 * (GET /pairs). L'annuaire ne sert que de carnet d'adresses : les pages, les recherches et les
 * textes bannis circulent directement entre bibliothèques.
 */
final class Annuaire
{
    private const MESSAGES = [
        'ERR_INVALID_ANNOUNCE_SECRET' => "Le secret d'annonce est absent ou faux : vérifiez BABEL_SECRET_ANNONCE (a-t-il été régénéré ?).",
        'ERR_INVALID_PARAMETER' => "L'URL publique est absente, mal écrite, ou pointe vers une adresse privée : lancez ngrok et renseignez BABEL_URL_PUBLIQUE (ou APP_URL).",
        'ERR_ALREADY_EXISTS' => "Cette URL est déjà celle d'une autre bibliothèque.",
        'ERR_PEER_UNREACHABLE' => "L'annuaire n'a pas pu lire {url}/api/v1/identite : le serveur et ngrok tournent-ils ? GET /identite répond-il en 200 avec du JSON ?",
        'ERR_IDENTITY_MISMATCH' => "L'identifiant renvoyé par GET /identite n'est pas celui de votre bibliothèque : vérifiez BABEL_IDENTIFIANT.",
        'ERR_TOO_MANY_REQUESTS' => 'Plus de 12 annonces en une minute : attendez un peu.',
    ];

    /**
     * S'annonce avec l'URL publique de ce serveur, puis met à jour la liste des pairs.
     *
     * @return array{bibliotheque: array<string, mixed>, pairs: list<array<string, mixed>>, annonce_suivante_s: int, avertissements: list<string>}
     *
     * @throws RuntimeException avec un message lisible (sans jamais y recopier le secret)
     */
    public function annoncer(): array
    {
        $url = rtrim((string) config('bibliotheque.url_publique'), '/');
        if ($url === '') {
            throw new RuntimeException("Aucune URL publique : renseignez BABEL_URL_PUBLIQUE (ou APP_URL) avec l'adresse ngrok.");
        }

        $reponse = $this->envoyer(fn () => $this->requete()->asJson()->post($this->adresse('/annonce'), ['url' => $url]), $url);
        $json = $reponse->json();

        if (! is_array($json) || ! is_array($json['pairs'] ?? null)) {
            throw new RuntimeException("La réponse de l'annuaire est hors contrat (pas de liste de pairs).");
        }

        $pairs = self::objets($json['pairs']);
        $this->synchroniser($pairs);

        $avertissements = [];
        foreach (is_array($json['avertissements'] ?? null) ? $json['avertissements'] : [] as $avertissement) {
            if (is_string($avertissement)) {
                $avertissements[] = $avertissement;
            }
        }

        return [
            'bibliotheque' => self::objet($json['bibliotheque'] ?? null),
            'pairs' => $pairs,
            'annonce_suivante_s' => is_int($json['annonce_suivante_s'] ?? null) ? $json['annonce_suivante_s'] : 300,
            'avertissements' => $avertissements,
        ];
    }

    /**
     * Relit la liste des pairs (GET /pairs, 30 appels par minute au plus) sans s'annoncer.
     *
     * @return list<array<string, mixed>>
     */
    public function relire(): array
    {
        $json = $this->envoyer(fn () => $this->requete()->get($this->adresse('/pairs')), '')->json();

        if (! is_array($json) || ! is_array($json['pairs'] ?? null)) {
            throw new RuntimeException("La réponse de l'annuaire est hors contrat (pas de liste de pairs).");
        }

        $pairs = self::objets($json['pairs']);
        $this->synchroniser($pairs);

        return $pairs;
    }

    /**
     * Les éléments d'une liste JSON qui sont des objets ; le reste, hors contrat, est écarté.
     *
     * @return list<array<string, mixed>>
     */
    private static function objets(mixed $liste): array
    {
        $objets = [];
        foreach (is_array($liste) ? $liste : [] as $element) {
            if (is_array($element)) {
                $objets[] = self::objet($element);
            }
        }

        return $objets;
    }

    /**
     * Un objet JSON : ses champs nommés (vide si ce n'est pas un objet).
     *
     * @return array<string, mixed>
     */
    private static function objet(mixed $valeur): array
    {
        $objet = [];
        foreach (is_array($valeur) ? $valeur : [] as $cle => $champ) {
            if (is_string($cle)) {
                $objet[$cle] = $champ;
            }
        }

        return $objet;
    }

    /**
     * Met à jour la table des bibliothèques du réseau. Un pair n'est « en ligne » que s'il s'est
     * annoncé depuis moins de 15 minutes. Une empreinte de clé qui change est datée (A9) : les
     * adresses enregistrées vers ce pair ne désignent plus les mêmes textes.
     *
     * @param  list<array<string, mixed>>  $pairs
     */
    public function synchroniser(array $pairs): void
    {
        $local = (string) config('bibliotheque.identifiant');
        $connus = [];

        foreach ($pairs as $pair) {
            $identifiant = $pair['identifiant'] ?? null;
            if (! is_string($identifiant) || $identifiant === $local || preg_match('/^[a-z0-9][a-z0-9-]{1,31}$/', $identifiant) !== 1) {
                continue;
            }

            $bibliotheque = Bibliotheque::query()->pairs()->firstOrNew(['identifiant' => $identifiant]);
            $empreinte = is_string($pair['empreinte_cle'] ?? null) ? $pair['empreinte_cle'] : null;
            $cleChangee = $bibliotheque->exists && $bibliotheque->empreinte_cle !== null && $empreinte !== null && $bibliotheque->empreinte_cle !== $empreinte;
            $enLigne = ($pair['en_ligne'] ?? false) === true;

            $bibliotheque->nom = is_string($pair['nom'] ?? null) && $pair['nom'] !== '' ? mb_substr($pair['nom'], 0, 100) : $identifiant;
            $bibliotheque->url = is_string($pair['url'] ?? null) ? rtrim($pair['url'], '/') : $bibliotheque->url;
            $bibliotheque->empreinte_cle = $empreinte ?? $bibliotheque->empreinte_cle;
            $bibliotheque->etat = $enLigne ? 'en_ligne' : 'hors_ligne';
            $bibliotheque->echecs = $enLigne ? 0 : (int) $bibliotheque->echecs;
            if (is_string($pair['derniere_annonce_le'] ?? null)) {
                $bibliotheque->dernier_contact_le = CarbonImmutable::parse($pair['derniere_annonce_le']);
            }
            if ($cleChangee) {
                $bibliotheque->cle_changee_le = now();
            }
            $bibliotheque->save();

            $connus[] = $identifiant;
        }

        // Une bibliothèque qui a disparu de l'annuaire n'est plus joignable par ce chemin.
        Bibliotheque::query()->pairs()->whereNotIn('identifiant', $connus)->whereNotNull('url')->update(['etat' => 'hors_ligne']);
    }

    private function adresse(string $chemin): string
    {
        $annuaire = rtrim((string) config('bibliotheque.annuaire'), '/');
        if ($annuaire === '') {
            throw new RuntimeException("Aucune adresse d'annuaire : renseignez BABEL_ANNUAIRE dans .env.");
        }

        return $annuaire.'/api/v1'.$chemin;
    }

    private function requete(): PendingRequest
    {
        $secret = config('bibliotheque.secret_annonce');
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException("Aucun secret d'annonce : renseignez BABEL_SECRET_ANNONCE dans .env (il ne s'affiche qu'une fois ; sinon régénérez-le).");
        }

        return Http::withToken($secret)->acceptJson()->timeout(10)->withOptions(Tls::options());
    }

    /** @param callable(): Response $appel */
    private function envoyer(callable $appel, string $url): Response
    {
        try {
            $reponse = $appel();
        } catch (ConnectionException $e) {
            // Sous Windows, PHP n'a souvent aucun certificat racine : « cURL error 60 ».
            $indice = str_contains($e->getMessage(), 'cURL error 60') || str_contains($e->getMessage(), 'cURL error 77')
                ? ' Certificats TLS manquants côté PHP : renseignez BABEL_CA_BUNDLE avec un fichier de certificats racine (.crt ou .pem).'
                : '';

            throw new RuntimeException("L'annuaire est injoignable : vérifiez BABEL_ANNUAIRE et votre connexion.".$indice);
        }

        if ($reponse->successful()) {
            return $reponse;
        }

        $code = $reponse->json('erreurs.0.code');
        $message = is_string($code) && isset(self::MESSAGES[$code])
            ? str_replace('{url}', $url, self::MESSAGES[$code])
            : "L'annuaire a répondu {$reponse->status()}".(is_string($code) ? " ({$code})" : '').'.';

        if ($reponse->status() === 429 && $reponse->header('Retry-After') !== '') {
            $message .= ' Réessayez dans '.(int) $reponse->header('Retry-After').' s.';
        }

        throw new RuntimeException($message);
    }
}
