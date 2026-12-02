<?php

namespace Tests\Support;

use RuntimeException;
use stdClass;
use Symfony\Component\Yaml\Yaml;

/**
 * Le contrat d'API (openapi.yaml, à la racine du dépôt) lu par les tests : les opérations qu'il déclare
 * et la vérification d'une réponse contre le schéma qu'il fixe pour ce statut.
 *
 * Le vérificateur couvre le sous-ensemble de JSON Schema que le contrat utilise : $ref, type (simple ou
 * liste), oneOf, const, enum, required, properties, additionalProperties: false, minProperties, items,
 * minItems/maxItems, minLength/maxLength, pattern, minimum/maximum et les formats date-time, uri, email, uuid.
 */
final class Contrat
{
    private const METHODES = ['get', 'post', 'put', 'patch', 'delete'];

    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

    /** @return array<string, mixed> */
    public static function spec(): array
    {
        return self::$spec ??= Yaml::parseFile(dirname(__DIR__, 2).'/openapi.yaml');
    }

    /**
     * Toutes les opérations du contrat, sous la forme « GET /pages/{adresse} ».
     *
     * @return list<string>
     */
    public static function operations(): array
    {
        $operations = [];
        foreach (self::spec()['paths'] as $chemin => $methodes) {
            foreach (array_keys($methodes) as $methode) {
                if (in_array($methode, self::METHODES, true)) {
                    $operations[] = strtoupper($methode).' '.$chemin;
                }
            }
        }

        return $operations;
    }

    /**
     * Vérifie qu'une réponse est conforme au contrat pour cette opération : le statut est déclaré, et le
     * corps respecte le schéma prévu pour ce statut (ou est vide quand le contrat n'en prévoit pas).
     *
     * @return list<string> les écarts (liste vide : conforme)
     */
    public static function ecarts(string $operation, int $statut, string $corps): array
    {
        [$methode, $chemin] = explode(' ', $operation, 2);
        $op = self::spec()['paths'][$chemin][strtolower($methode)] ?? null;
        if ($op === null) {
            return ["opération absente du contrat : $operation"];
        }

        $reponse = $op['responses'][(string) $statut] ?? null;
        if ($reponse === null) {
            return ["statut $statut non prévu par le contrat pour $operation (prévus : ".implode(', ', array_keys($op['responses'])).')'];
        }
        $reponse = self::resoudre($reponse);

        $schema = $reponse['content']['application/json']['schema'] ?? null;
        if ($schema === null) {
            return trim($corps) === '' ? [] : ["$operation $statut : le contrat ne prévoit pas de corps"];
        }

        $valeur = json_decode($corps, false);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ["$operation $statut : le corps n'est pas du JSON"];
        }

        return self::valider($valeur, $schema, '$');
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public static function valider(mixed $valeur, array $schema, string $ou): array
    {
        $schema = self::resoudre($schema);

        if (isset($schema['oneOf'])) {
            $valides = array_filter($schema['oneOf'], fn (array $s) => self::valider($valeur, $s, $ou) === []);

            return count($valides) === 1 ? [] : ["$ou : doit correspondre à exactement un des oneOf (".count($valides).' trouvés)'];
        }

        if (array_key_exists('const', $schema) && $valeur !== $schema['const']) {
            return ["$ou : doit valoir ".json_encode($schema['const'], JSON_UNESCAPED_UNICODE)];
        }
        if (isset($schema['enum']) && ! in_array($valeur, $schema['enum'], true)) {
            return ["$ou : valeur hors de l'énumération ".json_encode($schema['enum'], JSON_UNESCAPED_UNICODE)];
        }

        if (isset($schema['type'])) {
            $types = (array) $schema['type'];
            if (! self::typeParmi($valeur, $types)) {
                return ["$ou : type ".get_debug_type($valeur).' au lieu de '.implode('|', $types)];
            }
        }

        return match (true) {
            $valeur instanceof stdClass => self::validerObjet($valeur, $schema, $ou),
            is_array($valeur) => self::validerListe($valeur, $schema, $ou),
            is_string($valeur) => self::validerTexte($valeur, $schema, $ou),
            is_int($valeur) || is_float($valeur) => self::validerNombre($valeur, $schema, $ou),
            default => [],
        };
    }

    /** @param list<string> $types */
    private static function typeParmi(mixed $valeur, array $types): bool
    {
        foreach ($types as $type) {
            $ok = match ($type) {
                'null' => $valeur === null,
                'string' => is_string($valeur),
                'integer' => is_int($valeur),
                'number' => is_int($valeur) || is_float($valeur),
                'boolean' => is_bool($valeur),
                'array' => is_array($valeur),
                'object' => $valeur instanceof stdClass,
                default => throw new RuntimeException("type inconnu dans le contrat : $type"),
            };
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private static function validerObjet(stdClass $objet, array $schema, string $ou): array
    {
        $champs = get_object_vars($objet);
        $ecarts = [];

        foreach ($schema['required'] ?? [] as $requis) {
            if (! array_key_exists($requis, $champs)) {
                $ecarts[] = "$ou : champ obligatoire absent « $requis »";
            }
        }
        if (isset($schema['minProperties']) && count($champs) < $schema['minProperties']) {
            $ecarts[] = "$ou : au moins {$schema['minProperties']} champ(s)";
        }

        $proprietes = $schema['properties'] ?? [];
        foreach ($champs as $nom => $valeur) {
            if (isset($proprietes[$nom])) {
                array_push($ecarts, ...self::valider($valeur, $proprietes[$nom], "$ou.$nom"));
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $ecarts[] = "$ou : champ non prévu par le contrat « $nom »";
            }
        }

        return $ecarts;
    }

    /**
     * @param  list<mixed>  $liste
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private static function validerListe(array $liste, array $schema, string $ou): array
    {
        $ecarts = [];
        if (isset($schema['minItems']) && count($liste) < $schema['minItems']) {
            $ecarts[] = "$ou : au moins {$schema['minItems']} élément(s)";
        }
        if (isset($schema['maxItems']) && count($liste) > $schema['maxItems']) {
            $ecarts[] = "$ou : au plus {$schema['maxItems']} élément(s)";
        }
        if (isset($schema['items'])) {
            foreach (array_values($liste) as $i => $element) {
                array_push($ecarts, ...self::valider($element, $schema['items'], "{$ou}[$i]"));
            }
        }

        return $ecarts;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private static function validerTexte(string $texte, array $schema, string $ou): array
    {
        $ecarts = [];
        $longueur = mb_strlen($texte);
        if (isset($schema['minLength']) && $longueur < $schema['minLength']) {
            $ecarts[] = "$ou : au moins {$schema['minLength']} caractère(s)";
        }
        if (isset($schema['maxLength']) && $longueur > $schema['maxLength']) {
            $ecarts[] = "$ou : au plus {$schema['maxLength']} caractère(s)";
        }
        if (isset($schema['pattern']) && preg_match('~'.str_replace('~', '\~', $schema['pattern']).'~u', $texte) !== 1) {
            $ecarts[] = "$ou : ne respecte pas le motif {$schema['pattern']}";
        }

        $formatOk = match ($schema['format'] ?? null) {
            'date-time' => preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $texte) === 1,
            'uuid' => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $texte) === 1,
            'email' => filter_var($texte, FILTER_VALIDATE_EMAIL) !== false,
            'uri' => filter_var($texte, FILTER_VALIDATE_URL) !== false,
            default => true,
        };
        if (! $formatOk) {
            $ecarts[] = "$ou : format {$schema['format']} attendu";
        }

        return $ecarts;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private static function validerNombre(int|float $nombre, array $schema, string $ou): array
    {
        $ecarts = [];
        if (isset($schema['minimum']) && $nombre < $schema['minimum']) {
            $ecarts[] = "$ou : au moins {$schema['minimum']}";
        }
        if (isset($schema['maximum']) && $nombre > $schema['maximum']) {
            $ecarts[] = "$ou : au plus {$schema['maximum']}";
        }

        return $ecarts;
    }

    /**
     * Suit un $ref local (#/components/...) ; les autres clés à côté d'un $ref ne sont que de la documentation.
     *
     * @param  array<string, mixed>  $noeud
     * @return array<string, mixed>
     */
    private static function resoudre(array $noeud): array
    {
        while (isset($noeud['$ref'])) {
            $cible = self::spec();
            foreach (explode('/', substr($noeud['$ref'], 2)) as $morceau) {
                $cible = $cible[$morceau] ?? throw new RuntimeException("référence introuvable : {$noeud['$ref']}");
            }
            $noeud = $cible;
        }

        return $noeud;
    }
}
