<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\CreerJoueur;
use Doctrine\ORM\EntityManagerInterface;

final class CreerJoueurHandlerSpec { public function __construct(public EntityManagerInterface $em) {} }
