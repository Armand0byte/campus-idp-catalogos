#!/bin/sh
set -eu
export SCRIPT_FILENAME=/app/public/index.php SCRIPT_NAME=/index.php
export REQUEST_URI=/ready REQUEST_METHOD=GET SERVER_PROTOCOL=HTTP/1.1
export SERVER_NAME=localhost HTTP_HOST=localhost REMOTE_ADDR=127.0.0.1
result="$(cgi-fcgi -bind -connect 127.0.0.1:9000)"
case "$result" in
  *'"status":"ready"'*) exit 0 ;;
  *) exit 1 ;;
esac
