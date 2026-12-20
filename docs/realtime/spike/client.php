<?php
// Client de charge du spike JB-002 : N connexions WebSocket inactives, diffusion, coupure brutale, SIGTERM.
// php client.php <port> <pid-du-serveur> <niveaux séparés par des virgules, ex. 50,200,500>
declare(strict_types=1);

[$_, $port, $main, $niveauxArg] = $argv;
$main = (int) $main;
$niveaux = array_map('intval', explode(',', $niveauxArg));

function descendants(int $racine): array
{
    $enfants = [];
    foreach (glob('/proc/[0-9]*/stat') ?: [] as $f) {
        $stat = @file_get_contents($f);
        if (false === $stat || !preg_match('/^(\d+) \(.*\) \S (\d+)/s', $stat, $m)) {
            continue;
        }
        $enfants[(int) $m[2]][] = (int) $m[1];
    }
    $tous = [$racine];
    for ($i = 0; $i < count($tous); ++$i) {
        foreach ($enfants[$tous[$i]] ?? [] as $e) {
            $tous[] = $e;
        }
    }

    return $tous;
}

/** Memoire proportionnelle (PSS) de l'arbre de processus du serveur, en Mo : les pages partagees ne comptent qu'une fois. */
function pss(int $racine): float
{
    $total = 0;
    foreach (descendants($racine) as $pid) {
        $roll = @file_get_contents("/proc/$pid/smaps_rollup");
        if (false !== $roll && preg_match('/^Pss:\s+(\d+) kB/m', $roll, $m)) {
            $total += (int) $m[1];
        }
    }

    return round($total / 1024, 1);
}

function encoder(string $charge, int $opcode = 1): string
{
    $len = strlen($charge);
    $tete = chr(0x80 | $opcode);
    $tete .= $len < 126 ? chr(0x80 | $len) : chr(0x80 | 126).pack('n', $len);
    $masque = random_bytes(4);
    $masquee = '';
    for ($i = 0; $i < $len; ++$i) {
        $masquee .= $charge[$i] ^ $masque[$i % 4];
    }

    return $tete.$masque.$masquee;
}

/** @return array{list<array{int,string}>, string} */
function decoder(string $tampon): array
{
    $trames = [];
    while (strlen($tampon) >= 2) {
        $opcode = ord($tampon[0]) & 0x0F;
        $len = ord($tampon[1]) & 0x7F;
        $debut = 2;
        if (126 === $len) {
            if (strlen($tampon) < 4) {
                break;
            }
            $len = unpack('n', substr($tampon, 2, 2))[1];
            $debut = 4;
        } elseif (127 === $len) {
            if (strlen($tampon) < 10) {
                break;
            }
            $len = unpack('J', substr($tampon, 2, 8))[1];
            $debut = 10;
        }
        if (strlen($tampon) < $debut + $len) {
            break;
        }
        $trames[] = [$opcode, substr($tampon, $debut, $len)];
        $tampon = substr($tampon, $debut + $len);
    }

    return [$trames, $tampon];
}

function ouvrir(string $port)
{
    $s = @stream_socket_client("tcp://127.0.0.1:$port", $errno, $err, 5);
    if (false === $s) {
        return null;
    }
    stream_set_timeout($s, 5);
    $cle = base64_encode(random_bytes(16));
    fwrite($s, "GET / HTTP/1.1\r\nHost: 127.0.0.1:$port\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: $cle\r\nSec-WebSocket-Version: 13\r\n\r\n");
    $reponse = '';
    while (!str_contains($reponse, "\r\n\r\n")) {
        $morceau = fread($s, 1024);
        if (false === $morceau || '' === $morceau) {
            return null;
        }
        $reponse .= $morceau;
    }
    if (!str_starts_with($reponse, 'HTTP/1.1 101')) {
        return null;
    }
    stream_set_blocking($s, false);

    return $s;
}

/** Attend jusqu'a $delai s les trames de chaque socket ; appelle $quand($i, $opcode, $charge) ; s'arrete quand $fini() est vrai. */
function ecouter(array &$socks, array &$tampons, float $delai, callable $quand, callable $fini): void
{
    $limite = microtime(true) + $delai;
    while (microtime(true) < $limite && !$fini()) {
        $lire = array_filter($socks, static fn ($s): bool => is_resource($s));
        if ([] === $lire) {
            return;
        }
        $e = $x = null;
        if (false === @stream_select($lire, $e, $x, 0, 20000) || [] === $lire) {
            continue;
        }
        foreach ($lire as $i => $s) {
            $donnees = fread($s, 65536);
            if ('' === $donnees || false === $donnees) {
                if (feof($s)) {
                    $quand($i, -1, '');
                    fclose($s);
                    $socks[$i] = null;
                }
                continue;
            }
            [$trames, $tampons[$i]] = decoder($tampons[$i].$donnees);
            foreach ($trames as [$opcode, $charge]) {
                $quand($i, $opcode, $charge);
            }
        }
    }
}

function pourcentile(array $v, float $p): float
{
    sort($v);

    return round($v[(int) min(count($v) - 1, floor($p * count($v)))], 1);
}

function emettre(array $ligne): void
{
    echo json_encode($ligne, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

// ------------------------------------------------------------------ deroulement
$socks = [];
$tampons = [];
$repos = pss($main);
emettre(['phase' => 'repos', 'connexions' => 0, 'pss_mo' => $repos, 'processus' => count(descendants($main))]);

foreach ($niveaux as $niveau) {
    $debut = microtime(true);
    $echecs = 0;
    for ($i = count($socks); $i < $niveau; ++$i) {
        $s = ouvrir($port);
        if (null === $s) {
            ++$echecs;
            continue;
        }
        $socks[$i] = $s;
        $tampons[$i] = '';
    }
    $dureeOuverture = round(microtime(true) - $debut, 2);
    usleep(1500000);
    $actives = count(array_filter($socks, 'is_resource'));
    $pss = pss($main);

    // Diffusion : la connexion 0 envoie un message, le serveur le renvoie a TOUS ; on mesure jusqu'au dernier recu.
    $durees = [];
    for ($essai = 0; $essai < 20; ++$essai) {
        $recus = [];
        $jeton = "ping:$essai:".bin2hex(random_bytes(4));
        $t0 = microtime(true);
        fwrite($socks[0], encoder($jeton));
        ecouter(
            $socks,
            $tampons,
            3.0,
            static function (int $i, int $opcode, string $charge) use (&$recus, $jeton): void {
                if (1 === $opcode && $charge === $jeton) {
                    $recus[$i] = true;
                }
            },
            static function () use (&$recus, &$socks): bool {
                return count($recus) >= count(array_filter($socks, 'is_resource'));
            },
        );
        $durees[] = (microtime(true) - $t0) * 1000;
        if (count($recus) < $actives) {
            $durees[] = 3000.0;
        }
    }
    emettre([
        'phase' => 'niveau', 'connexions' => $actives, 'echecs_ouverture' => $echecs, 'ouverture_s' => $dureeOuverture,
        'pss_mo' => $pss, 'ko_en_plus_par_connexion' => $actives > 0 ? round(($pss - $repos) * 1024 / $actives, 1) : 0,
        'diffusion_ms_p50' => pourcentile($durees, 0.5), 'diffusion_ms_p95' => pourcentile($durees, 0.95), 'diffusion_ms_max' => round(max($durees), 1),
    ]);
}

// Coupure brutale : 10 % des clients disparaissent sans trame de fermeture (RST), le serveur doit s'en apercevoir.
$avant = count(array_filter($socks, 'is_resource'));
$aCouper = (int) floor($avant / 10);
$coupes = 0;
for ($i = $avant - 1; $i > 0 && $coupes < $aCouper; --$i) {
    if (!is_resource($socks[$i] ?? null)) {
        continue;
    }
    $brut = socket_import_stream($socks[$i]);
    socket_set_option($brut, SOL_SOCKET, SO_LINGER, ['l_onoff' => 1, 'l_linger' => 0]);
    fclose($socks[$i]);
    $socks[$i] = null;
    ++$coupes;
}
sleep(2);
$stats = null;
fwrite($socks[0], encoder('stats'));
ecouter($socks, $tampons, 3.0, static function (int $i, int $opcode, string $charge) use (&$stats): void {
    if (0 === $i && 1 === $opcode && str_starts_with($charge, '{')) {
        $stats = json_decode($charge, true);
    }
}, static fn (): bool => null !== $stats);
emettre(['phase' => 'coupure_brutale', 'clients_coupes' => $coupes, 'connexions_vues_par_le_serveur' => $stats['connexions'] ?? null, 'attendu' => $avant - $coupes, 'pss_mo_apres' => pss($main)]);

// Arret propre : SIGTERM au serveur avec les connexions encore ouvertes.
$ouvertes = count(array_filter($socks, 'is_resource'));
$fermeturesRecues = 0;
$eof = 0;
$t0 = microtime(true);
posix_kill($main, SIGTERM);
$mort = false;
$limite = $t0 + 20;
while (microtime(true) < $limite) {
    ecouter($socks, $tampons, 0.2, static function (int $i, int $opcode) use (&$fermeturesRecues, &$eof): void {
        if (8 === $opcode) {
            ++$fermeturesRecues;
        } elseif (-1 === $opcode) {
            ++$eof;
        }
    }, static fn (): bool => false);
    if (!file_exists("/proc/$main") || str_contains((string) @file_get_contents("/proc/$main/stat"), ') Z ')) {
        $mort = true;
        break;
    }
}
emettre(['phase' => 'sigterm', 'connexions_ouvertes' => $ouvertes, 'serveur_arrete' => $mort, 'duree_s' => round(microtime(true) - $t0, 2), 'trames_close_recues' => $fermeturesRecues, 'fins_de_flux' => $eof]);
