<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Le joueur de la requete (`#[CurrentUser]`). L'identifiant secret (uuid) n'est PAS l'identifiant d'utilisateur de Symfony :
 * celui-ci apparait dans les journaux de securite et les jetons, il est donc une empreinte non reversible de l'uuid.
 */
final readonly class JoueurAuthentifie implements UserInterface
{
    public function __construct(private string $id, private string $pseudo)
    {
    }

    /** L'uuid secret : pour poser une commande ou une requete, jamais pour une reponse ni un journal. */
    public function id(): string
    {
        return $this->id;
    }

    public function pseudo(): string
    {
        return $this->pseudo;
    }

    public function getRoles(): array
    {
        return ['ROLE_JOUEUR'];
    }

    public function getUserIdentifier(): string
    {
        return substr(hash('sha256', $this->id), 0, 16);
    }
}
