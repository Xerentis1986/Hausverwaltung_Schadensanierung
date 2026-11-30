"""Local SQLite online backup with integrity check. No credentials or upload."""
import sqlite3, os, sys
from pathlib import Path
from datetime import datetime
root=Path(__file__).resolve().parent
source=Path(os.environ.get('MASTERDESK_DATA',root/'data'))/'masterdesk.sqlite3'
if not source.is_file(): sys.exit('Keine Datenbank vorhanden. Anwendung zuerst einrichten.')
target=root/'backups'/('masterdesk-'+datetime.now().strftime('%Y%m%d-%H%M%S-%f')+'.sqlite3');target.parent.mkdir(exist_ok=True)
with sqlite3.connect(source) as src, sqlite3.connect(target) as dst:
    src.backup(dst)
    if dst.execute('PRAGMA integrity_check').fetchone()[0]!='ok': sys.exit('Integritätsprüfung fehlgeschlagen; Sicherung nicht verwenden.')
print('Sicherung erstellt und Integrität geprüft:',target)
print('Enthält vertrauliche Daten; geschützt aufbewahren. Wiederherstellung nur bei gestopptem Server in einen separaten Datenordner testen.')
