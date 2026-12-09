#!/bin/bash
set -e

# Usage: ./restore.bash [-f]
#   -f  Force a fresh download: remove the cached latest_backup and fetch it from the server again.

FORCE_DOWNLOAD=false
while getopts ":f" opt; do
  case "$opt" in
    f) FORCE_DOWNLOAD=true ;;
    *)
      echo "Usage: $0 [-f]" >&2
      exit 1
      ;;
  esac
done

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LOCAL_BACKUP="$SCRIPT_DIR/latest_backup.sql.gz"

# Load Laravel .env file (relative to this script, not the working directory)
set -o allexport
source "$SCRIPT_DIR/../.env"
set +o allexport

# -f: drop the cached backup so it gets downloaded again
if [[ "$FORCE_DOWNLOAD" == true && -f "$LOCAL_BACKUP" ]]; then
  echo "🔄 Removing cached backup: $LOCAL_BACKUP"
  rm -f "$LOCAL_BACKUP"
fi

# Reuse a locally cached backup if present, otherwise fetch the latest from the server
if [[ -f "$LOCAL_BACKUP" ]]; then
  echo "✅ Using cached backup: $LOCAL_BACKUP"
else
  # Find latest backup (last 7 days)
  LATEST_BACKUP=$(ssh -p "$REMOTE_PORT" "$REMOTE_USER@$REMOTE_HOST" \
      "find $REMOTE_BACKUP_DIR -type f -name '*.sql.gz' -mtime -7 | sort | tail -n 1")

  if [[ -z "$LATEST_BACKUP" ]]; then
    echo "❌ No backup found in last 7 days on $REMOTE_HOST"
    exit 1
  fi

  echo "✅ Latest backup: $LATEST_BACKUP"

  # Download into the scripts directory
  scp -P "$REMOTE_PORT" "$REMOTE_USER@$REMOTE_HOST:$LATEST_BACKUP" "$LOCAL_BACKUP"
fi

# Drop & recreate DB
docker exec -i "zitazi-mysql" mysql -u"root" -p"$DB_PASSWORD" \
    -e "DROP DATABASE IF EXISTS \`zitazi\`; CREATE DATABASE \`zitazi\`;"

# Restore backup
gunzip < "$LOCAL_BACKUP" | \
docker exec -i "zitazi-mysql" mysql -u"root" -p"$DB_PASSWORD" "zitazi"

echo "✅ Restore completed!"
