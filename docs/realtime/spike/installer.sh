#!/bin/sh
# Installe les bibliotheques PHP pures de chaque prototype (les extensions sont dans les Dockerfile).
docker run --rm -v "$PWD:/spike" spike-base sh -c '
cd /spike/workerman && composer require workerman/workerman --no-interaction
cd /spike/ratchet   && composer require cboden/ratchet --no-interaction
cd /spike/amphp     && composer require amphp/websocket-server --no-interaction'
