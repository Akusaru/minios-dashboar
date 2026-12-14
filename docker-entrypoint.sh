#!/bin/sh
set -eu
mkdir -p "${APP_STORAGE:-/var/www/storage}" "${APP_STACKS:-/var/www/stacks}"
chown -R www-data:www-data "${APP_STORAGE:-/var/www/storage}" "${APP_STACKS:-/var/www/stacks}"
# Grant the Apache worker access to the Docker socket for container management.
if [ -S /var/run/docker.sock ]; then
  socket_gid="$(stat -c '%g' /var/run/docker.sock)"
  socket_group="$(getent group "$socket_gid" | cut -d: -f1 || true)"
  if [ -z "$socket_group" ]; then
    groupadd -g "$socket_gid" dockersock
    socket_group=dockersock
  fi
  usermod -aG "$socket_group" www-data
fi
exec apache2-foreground
