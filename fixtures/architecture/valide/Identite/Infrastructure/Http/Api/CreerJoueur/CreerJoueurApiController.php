<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\CreerJoueur;
use App\Identite\Application\Command\CreerJoueur\CreerJoueurCommand;
use App\Shared\Application\CommandBusInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreerJoueurApiController { public function __construct(private CommandBusInterface $bus) {} public function __invoke(): Response { $this->bus->dispatch(new CreerJoueurCommand("Lea")); return new Response(); } }
