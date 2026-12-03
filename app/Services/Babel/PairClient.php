<?php

namespace App\Services\Babel;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Support\Babel\Tls;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Les appels de notre serveur vers une autre bibliothèque (porte réseau d'un pair).
 *
 * Un pair a 2 secondes pour répondre. Éteint, trop lent ou hors contrat : 502 ERR_PEER_UNREACHABLE
 * et son compteur d'échecs augmente (hors ligne au troisième de suite). Un 429 n'est pas un échec :
 * 503 ERR_PEER_BUSY avec le Retry-After du pair.
 */
final class PairClient
{
    public const DELAI_SECONDES = 2;

    /**
     * @param  array<string, mixed>  $query
     * @param  string|null  $jeton  le jeton réseau, pour la seule route qui l'exige (GET /textes-bannis)
     * @return array<mixed> le JSON décodé de la réponse 2xx
     */
    public function get(Bibliotheque $pair, string $chemin, array $query = [], ?string $jeton = null): array
    {
        return $this->appeler($pair, function () use ($pair, $chemin, $query, $jeton) {
            $requete = $this->requete($pair);
            if ($jeton !== null) {
                $requete = $requete->withToken($jeton);
            }

            return $requete->get($this->url($pair, $chemin), $query);
        });
    }

    /**
     * @param  array<string, mixed>  $corps
     * @return array<mixed>
     */
    public function post(Bibliotheque $pair, string $chemin, array $corps): array
    {
        return $this->appeler($pair, fn () => $this->requete($pair)->asJson()->post($this->url($pair, $chemin), $corps));
    }

    /**
     * Lit des pages chez un pair avec POST /lectures (50 au plus par appel).
     *
     * @param  list<string>  $adresses
     * @return array<string, string|null> adresse => texte (null si le pair a refusé l'adresse)
     */
    public function lire(Bibliotheque $pair, array $adresses): array
    {
        $textes = [];
        foreach (array_chunk($adresses, 50) as $lot) {
            $reponse = $this->post($pair, '/lectures', ['adresses' => $lot]);
            $elements = $reponse['elements'] ?? null;
            if (! is_array($elements) || count($elements) !== count($lot)) {
                $this->echec($pair);
            }
            foreach ($elements as $i => $element) {
                $texte = $element['texte'] ?? null;
                if ($texte !== null && (! is_string($texte) || preg_match('/^[a-z ,.]{3200}$/', $texte) !== 1)) {
                    $this->echec($pair);
                }
                $textes[$lot[$i]] = $texte;
            }
        }

        return $textes;
    }

    private function url(Bibliotheque $pair, string $chemin): string
    {
        return rtrim((string) $pair->url, '/').'/api/v1'.$chemin;
    }

    private function requete(Bibliotheque $pair): PendingRequest
    {
        // Les pairs sont souvent derrière ngrok gratuit : sans cet en-tête, sa page d'avertissement HTML
        // remplace la réponse JSON.
        return Http::timeout(self::DELAI_SECONDES)->acceptJson()->withHeaders(['ngrok-skip-browser-warning' => '1'])->withOptions(Tls::options());
    }

    /**
     * @param  callable(): Response  $appel
     * @return array<mixed>
     */
    private function appeler(Bibliotheque $pair, callable $appel): array
    {
        if (blank($pair->url)) {
            $this->echec($pair);
        }

        try {
            $reponse = $appel();
        } catch (ConnectionException) {
            $this->echec($pair);
        }

        if ($reponse->status() === 429) {
            $attente = (string) max(1, (int) $reponse->header('Retry-After'));
            throw ErreurApi::une(503, 'ERR_PEER_BUSY', 'bibliotheque', "La bibliothèque {$pair->identifiant} est occupée, réessayez plus tard.", ['Retry-After' => $attente]);
        }

        $json = $reponse->json();
        if ($reponse->status() === 404 && is_array($json) && isset($json['erreurs'][0]['code'])) {
            // Réponse du contrat (ressource inconnue chez le pair) : ce n'est pas un échec du pair.
            $this->succes($pair);
            throw new ErreurApi(404, $json['erreurs']);
        }

        if (! $reponse->successful() || ! is_array($json)) {
            $this->echec($pair);
        }

        $this->succes($pair);

        return $json;
    }

    public function echec(Bibliotheque $pair): never
    {
        $pair->echecs++;
        if ($pair->echecs >= 3) {
            $pair->etat = 'hors_ligne';
        }
        $pair->save();

        throw ErreurApi::une(502, 'ERR_PEER_UNREACHABLE', 'bibliotheque', "La bibliothèque {$pair->identifiant} ne répond pas.");
    }

    private function succes(Bibliotheque $pair): void
    {
        $pair->forceFill(['echecs' => 0, 'etat' => 'en_ligne', 'dernier_contact_le' => now()])->save();
    }
}
