<?php

namespace App\Exceptions;

use Babel\Moteur\Erreur\CodeErreur;
use Babel\Moteur\Erreur\ErreurMoteur;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Une erreur du contrat d'API : toujours {"erreurs": [{"code", "champ", "message"}]}.
 * Le statut HTTP est celui que fixe le contrat.
 */
final class ErreurApi extends RuntimeException
{
    /**
     * @param  list<array{code: string, champ: string|null, message: string}>  $erreurs
     * @param  array<string, string>  $entetes
     */
    public function __construct(
        public readonly int $statut,
        public readonly array $erreurs,
        public readonly array $entetes = [],
    ) {
        parent::__construct(implode(', ', array_column($erreurs, 'code')));
    }

    /** @param array<string, string> $entetes */
    public static function une(int $statut, string $code, ?string $champ, string $message, array $entetes = []): self
    {
        return new self($statut, [['code' => $code, 'champ' => $champ, 'message' => $message]], $entetes);
    }

    public static function parametreInvalide(string $champ, string $message): self
    {
        return self::une(422, 'ERR_INVALID_PARAMETER', $champ, $message);
    }

    public static function introuvable(string $champ = 'id'): self
    {
        return self::une(404, 'ERR_NOT_FOUND', $champ, "Cette ressource n'existe pas ou n'est pas visible.");
    }

    /**
     * Traduit une erreur du moteur : 404 si la liste ne contient que des ERR_OUT_OF_BOUNDS
     * (l'adresse est bien écrite, la page n'existe pas), sinon 422.
     */
    public static function depuisMoteur(ErreurMoteur $e): self
    {
        return new self(self::statutPourErreursMoteur($e), $e->versTableau());
    }

    public static function statutPourErreursMoteur(ErreurMoteur $e): int
    {
        foreach ($e->erreurs() as $erreur) {
            if ($erreur->code !== CodeErreur::HorsLimites) {
                return 422;
            }
        }

        return 404;
    }

    public function enReponse(): JsonResponse
    {
        return response()->json(['erreurs' => $this->erreurs], $this->statut, $this->entetes);
    }
}
