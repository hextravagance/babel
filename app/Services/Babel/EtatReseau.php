<?php

namespace App\Services\Babel;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;

/**
 * A9 : l'état du réseau vu d'ici. Les chiffres viennent de ce que retiennent l'annuaire (toutes les
 * 5 minutes) et nos propres appels aux pairs (hors ligne au 3ᵉ échec de suite) ; « sonder » un pair
 * l'appelle tout de suite sur GET /identite.
 */
final class EtatReseau
{
    public function __construct(private readonly PairClient $client) {}

    /**
     * @return array{connus: int, en_ligne: int, hors_ligne: int, inconnus: int, cles_changees: int, dernier_contact_le: ?string}
     */
    public function resume(): array
    {
        $pairs = Bibliotheque::query()->pairs()->whereNotNull('url');
        $parEtat = (clone $pairs)->toBase()->selectRaw('etat, count(*) as nombre')->groupBy('etat')->pluck('nombre', 'etat');
        $dernier = (clone $pairs)->max('dernier_contact_le');

        return [
            'connus' => (int) $parEtat->sum(),
            'en_ligne' => (int) ($parEtat['en_ligne'] ?? 0),
            'hors_ligne' => (int) ($parEtat['hors_ligne'] ?? 0),
            'inconnus' => (int) ($parEtat['inconnu'] ?? 0),
            'cles_changees' => (clone $pairs)->whereNotNull('cle_changee_le')->count(),
            'dernier_contact_le' => is_string($dernier) ? $dernier : null,
        ];
    }

    /**
     * Appelle le pair sur GET /identite et met à jour son état. Si l'empreinte de sa clé n'est plus
     * celle qu'on connaissait, la date du changement est retenue.
     *
     * @return array{joignable: bool, message: string}
     */
    public function sonder(Bibliotheque $pair): array
    {
        try {
            $identite = $this->client->get($pair, '/identite');
        } catch (ErreurApi $e) {
            $pair->refresh();

            return ['joignable' => false, 'message' => ($e->erreurs[0]['message'] ?? 'Le pair ne répond pas.')." Échecs de suite : {$pair->echecs}."];
        }

        if (($identite['identifiant'] ?? null) !== $pair->identifiant) {
            return ['joignable' => true, 'message' => "Le pair répond, mais sous l'identifiant « ".(is_string($identite['identifiant'] ?? null) ? $identite['identifiant'] : '?').' ».'];
        }

        $empreinte = is_string($identite['empreinte_cle'] ?? null) ? $identite['empreinte_cle'] : null;
        if ($empreinte !== null && $pair->empreinte_cle !== null && $empreinte !== $pair->empreinte_cle) {
            $pair->forceFill(['empreinte_cle' => $empreinte, 'cle_changee_le' => now()])->save();

            return ['joignable' => true, 'message' => 'Le pair répond, mais sa clé a changé : ses adresses enregistrées ne désignent plus les mêmes textes.'];
        }
        if ($empreinte !== null && $pair->empreinte_cle === null) {
            $pair->forceFill(['empreinte_cle' => $empreinte])->save();
        }

        return ['joignable' => true, 'message' => 'Le pair répond, avec la clé attendue.'];
    }
}
