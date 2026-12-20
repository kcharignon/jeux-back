<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryLoader;

use App\Salle\Application\Loader\SalleLoader;
use App\Salle\Application\Query\LireSalle\SalleDTO;

/** Double idiot : rend ce que le test a programme et note ses appels. Filtre d'expiration et `estMoi` sont le travail du vrai Loader. */
final class SalleInMemoryLoader implements SalleLoader
{
    private ?SalleDTO $parCode = null;
    private ?SalleDTO $courante = null;
    /** @var list<array{string, string, \DateTimeImmutable}> */
    private array $appelsParCode = [];
    /** @var list<array{string, \DateTimeImmutable}> */
    private array $appelsCourante = [];

    public function programmerParCode(?SalleDTO $salle): void
    {
        $this->parCode = $salle;
    }

    public function programmerCourante(?SalleDTO $salle): void
    {
        $this->courante = $salle;
    }

    public function lireParCode(string $code, string $joueurId, \DateTimeImmutable $maintenant): ?SalleDTO
    {
        $this->appelsParCode[] = [$code, $joueurId, $maintenant];

        return $this->parCode;
    }

    public function lireCourante(string $joueurId, \DateTimeImmutable $maintenant): ?SalleDTO
    {
        $this->appelsCourante[] = [$joueurId, $maintenant];

        return $this->courante;
    }

    /** @return list<array{string, string, \DateTimeImmutable}> */
    public function appelsParCode(): array
    {
        return $this->appelsParCode;
    }

    /** @return list<array{string, \DateTimeImmutable}> */
    public function appelsCourante(): array
    {
        return $this->appelsCourante;
    }
}
