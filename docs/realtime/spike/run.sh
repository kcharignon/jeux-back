#!/bin/sh
# Lance le serveur d'un prototype puis le client de charge, dans un conteneur jetable.
# usage : ./run.sh <image> <dossier> [options docker ...]    ex. ./run.sh spike-base amphp
image=$1; dossier=$2; shift 2
docker run --rm --ulimit nofile=65536:65536 -v "$PWD:/spike" "$@" "$image" sh -c "
cd /spike/$dossier
php server.php start > /tmp/srv.log 2>&1 &
echo \$! > /tmp/pid
sleep 3
php /spike/client.php 2346 \$(cat /tmp/pid) 50,200,500
echo '--- sortie du serveur :'; head -c 400 /tmp/srv.log
"
