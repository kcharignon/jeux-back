<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Security;

use App\Identite\Application\Command\ProlongerJoueur\ProlongerJoueurCommand;
use App\Identite\Application\Query\AuthentifierJoueur\AuthentifierJoueurQuery;
use App\Identite\Application\Query\AuthentifierJoueur\JoueurAuthentifieDTO;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * `Authorization: Bearer <uuid v7>` (ADR 0007). Pas de jeton signe, pas de cookie : l'uuid est cherche en base.
 *
 * Absent, mal forme, inconnu ou expire donnent TOUS la meme reponse : `401 NON_AUTHENTIFIE`, sans en-tete qui les distingue.
 * Un joueur authentifie a qui il reste moins de 4 h de vie est prolonge de 8 h (au plus une ecriture toutes les 4 h).
 */
final class UuidAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const EN_TETE = '/^Bearer ([0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})$/D';

    public function __construct(private readonly QueryBusInterface $requetes, private readonly CommandBusInterface $commandes)
    {
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        if (1 !== preg_match(self::EN_TETE, (string) $request->headers->get('Authorization'), $correspondance)) {
            throw new AuthenticationException();
        }
        $uuid = strtolower($correspondance[1]);

        return new SelfValidatingPassport(new UserBadge($uuid, fn (string $id): JoueurAuthentifie => $this->charger($id)));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->reponseNonAuthentifie();
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->reponseNonAuthentifie();
    }

    private function charger(string $uuid): JoueurAuthentifie
    {
        $dto = $this->requetes->ask(new AuthentifierJoueurQuery($uuid));
        if (!$dto instanceof JoueurAuthentifieDTO) {
            throw new UserNotFoundException();
        }
        if ($dto->aProlonger) {
            $this->commandes->dispatch(new ProlongerJoueurCommand($dto->id));
        }

        return new JoueurAuthentifie($dto->id, $dto->pseudo);
    }

    private function reponseNonAuthentifie(): Response
    {
        return new JsonResponse(['error' => ['message' => 'NON_AUTHENTIFIE']], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
    }
}
