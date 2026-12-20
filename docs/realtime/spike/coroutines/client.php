<?php
declare(strict_types=1);
function ouvrir() { $s = stream_socket_client('tcp://127.0.0.1:2346'); fwrite($s, "GET / HTTP/1.1\r\nHost: x\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nSec-WebSocket-Version: 13\r\n\r\n"); $r = ''; while (!str_contains($r, "\r\n\r\n")) { $r .= fread($s, 1024); } return $s; }
function trame(string $t): string { $m = random_bytes(4); $o = ''; for ($i = 0; $i < strlen($t); ++$i) { $o .= $t[$i] ^ $m[$i % 4]; } return "\x81".chr(0x80 | strlen($t)).$m.$o; }
$a = ouvrir(); $b = ouvrir(); usleep(200000);
$t0 = microtime(true);
fwrite($a, trame('a')); fwrite($b, trame('b'));
fread($a, 64); fread($b, 64);
printf("deux messages de 0,5 s bloquants : total %.2f s\n", microtime(true) - $t0);
