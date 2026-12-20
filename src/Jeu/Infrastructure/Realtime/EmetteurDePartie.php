<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\PartieDTO;
use App\Shared\Application\Realtime\Message;
use App\Shared\Domain\Interface\Clock;

/**
 * Fabrique les messages de partie du protocole (`game.*`) : la forme est celle des schemas de `docs/realtime/schemas/`.
 * Le dessin n'est jamais dans la vue (trop gros pour une trame) : la vue en donne le nombre d'actions (`dessinCompte`), et le
 * dessin voyage par `game.dessin` (a la jonction) puis par `game.event` `dessin.action` (en direct).
 */
final readonly class EmetteurDePartie
{
    /** Taille visee d'un `game.dessin` : bien sous les 16 Kio d'une trame. */
    private const TAILLE_MAX_DESSIN = 12_000;
    /** Les evenements que le client recoit tels quels, en plus de la vue (les autres ne servent qu'a rafraichir la vue). */
    public const EVENEMENTS_RELAYES = ['dessin.action', 'tentative.resultat', 'joueur.a_trouve'];

    public function __construct(private Clock $horloge)
    {
    }

    public function snapshot(PartieDTO $partie): Message
    {
        $vue = $partie->vue ?? throw new \LogicException('Un instantane suppose une vue.');
        unset($vue['dessin']);
        $vue['dessinCompte'] = count(self::actionsDeDessin($partie));

        return new Message('game.snapshot', [
            'partieId' => $partie->id,
            'jeu' => $partie->jeu,
            'seq' => $partie->seq,
            'heureServeurMs' => self::ms($this->horloge->maintenant()),
            'vue' => $vue,
        ]);
    }

    /**
     * Le dessin deja fait, en morceaux de taille raisonnable, dans l'ordre. Vide s'il n'y a rien.
     *
     * @return list<Message>
     */
    public function dessin(PartieDTO $partie): array
    {
        $actions = self::actionsDeDessin($partie);
        $messages = [];
        $depuis = 0;
        $morceau = [];
        $taille = 0;
        foreach ($actions as $action) {
            $poids = strlen(json_encode($action, \JSON_THROW_ON_ERROR));
            if ([] !== $morceau && $taille + $poids > self::TAILLE_MAX_DESSIN) {
                $messages[] = $this->messageDessin($partie->id, $depuis, $morceau);
                $depuis += count($morceau);
                $morceau = [];
                $taille = 0;
            }
            $morceau[] = $action;
            $taille += $poids;
        }
        if ([] !== $morceau) {
            $messages[] = $this->messageDessin($partie->id, $depuis, $morceau);
        }

        return $messages;
    }

    public function evenement(string $partieId, EvenementPartieDTO $evenement): Message
    {
        return new Message('game.event', ['partieId' => $partieId, 'nom' => $evenement->type, 'donnees' => $evenement->donnees], null, $evenement->seq);
    }

    public function accuse(string $id, ?int $seq = null): Message
    {
        return new Message('ack', null === $seq ? [] : ['seq' => $seq], $id);
    }

    /**
     * @param list<mixed> $actions
     */
    private function messageDessin(string $partieId, int $depuis, array $actions): Message
    {
        return new Message('game.dessin', ['partieId' => $partieId, 'depuis' => $depuis, 'actions' => $actions]);
    }

    /** @return list<mixed> */
    private static function actionsDeDessin(PartieDTO $partie): array
    {
        $dessin = $partie->vue['dessin'] ?? [];

        return is_array($dessin) ? array_values($dessin) : [];
    }

    private static function ms(\DateTimeImmutable $instant): int
    {
        return $instant->getTimestamp() * 1000 + intdiv((int) $instant->format('u'), 1000);
    }
}
