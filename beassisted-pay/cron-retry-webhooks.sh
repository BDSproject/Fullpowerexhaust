#!/usr/bin/env bash
# ============================================================================
# Beassisted Pay - relance des notifications « payé » non livrées (cron).
# À planifier toutes les 5-15 minutes pour rattraper les sites marchands
# momentanément indisponibles.
#
# Usage : bash cron-retry-webhooks.sh
# Lit `backend_url` et `admin_token` depuis config.local.php (le même dossier).
# ============================================================================
set -u
DIR="$(cd "$(dirname "$0")" && pwd)"

# Extrait la config du backend (sans exposer de secrets dans le cron lui-même)
CONF=$(php -r '
  $f = $argv[1] . "/config.local.php";
  if (!is_file($f)) { fwrite(STDERR, "config.local.php absent\n"); exit(1); }
  $c = require $f;
  echo json_encode(["backend_url" => $c["backend_url"] ?? "", "admin_token" => $c["admin_token"] ?? ""]);
' "$DIR") || exit 1

BACKEND_URL=$(php -r 'echo json_decode($argv[1], true)["backend_url"] ?? "";' "$CONF")
ADMIN_TOKEN=$(php -r 'echo json_decode($argv[1], true)["admin_token"] ?? "";' "$CONF")

if [ -z "$BACKEND_URL" ] || [ -z "$ADMIN_TOKEN" ]; then
  echo "backend_url ou admin_token manquant dans config.local.php" >&2
  exit 1
fi

RESP=$(curl -s -X POST -H "Authorization: Bearer $ADMIN_TOKEN" "$BACKEND_URL/admin/retry-webhooks")
echo "$RESP"

# Sortie non bloquante : le cron continue même si le backend est indisponible
exit 0
