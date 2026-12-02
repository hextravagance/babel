<?php

namespace App\Support\Babel;

/** Options TLS des appels HTTP sortants : le bundle de certificats racine choisi dans .env, s'il existe. */
final class Tls
{
    /** @return array<string, mixed> */
    public static function options(): array
    {
        $bundle = config('bibliotheque.ca_bundle');

        return is_string($bundle) && $bundle !== '' && is_file($bundle) ? ['verify' => $bundle] : [];
    }
}
