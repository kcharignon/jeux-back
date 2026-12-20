<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\CreerJoueur;
use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\Joueur;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CreerJoueurHandler { public function __construct(private JoueurRepository $repo) {} public function __invoke(CreerJoueurCommand $c): ?Joueur { return $this->repo->trouver($c->pseudo); } }
