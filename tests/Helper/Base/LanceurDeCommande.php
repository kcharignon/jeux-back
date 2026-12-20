<?php

declare(strict_types=1);

namespace App\Tests\Helper\Base;

/**
 * Lance un programme sans rien ecrire sur la sortie du test (ADR 0008 point 10).
 */
final class LanceurDeCommande
{
    /**
     * @param list<string> $commande
     *
     * @return array{code: int, sortie: string}
     */
    public static function lancer(array $commande, string $dossier): array
    {
        $processus = proc_open($commande, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes, $dossier);
        if (!is_resource($processus)) {
            throw new \RuntimeException('Impossible de lancer : '.implode(' ', $commande));
        }

        $sortie = (string) stream_get_contents($tubes[1]);
        $erreurs = (string) stream_get_contents($tubes[2]);
        fclose($tubes[1]);
        fclose($tubes[2]);

        return ['code' => proc_close($processus), 'sortie' => $sortie.$erreurs];
    }
}
