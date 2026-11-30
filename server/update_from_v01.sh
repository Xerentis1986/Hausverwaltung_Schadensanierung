#!/bin/sh
cd "$(dirname "$0")"
echo 'Beide MasterDesk-Server müssen beendet sein. Die alte Datenbank bleibt unverändert.'
python3 migrate_from_v01.py "$@"
