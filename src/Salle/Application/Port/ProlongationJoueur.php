<?php

declare(strict_types=1);

namespace App\Salle\Application\Port;

/**
 * Port vers le contexte `Identite` : un joueur membre d'une salle non expiree n'expire jamais avant elle (ADR 0007
 * point 4). Adapte dans `Infrastructure/Acl/` ; `Salle` n'importe jamais `Identite`.
 */
interface ProlongationJoueur
{
    /** Repousse l'expiration du joueur jusqu'a cet instant, au moins (jamais plus tot que ce qu'il a deja). */
    public function prolongerJusqua(string $joueurId, \DateTimeImmutable $instant): void;
}
