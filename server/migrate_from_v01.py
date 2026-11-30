"""Non-destructive import of an existing local MasterDesk database into a fresh install.
Run with both servers stopped. Source and target are never overwritten.
"""
import argparse, os, sqlite3, tempfile, shutil
from contextlib import closing
from pathlib import Path

def migrate(source: Path, target: Path):
    source=source.expanduser().resolve(); target=target.expanduser().resolve()
    if not source.is_file(): raise ValueError('Quelldatenbank nicht gefunden')
    if source==target or target.exists(): raise ValueError('Zieldatenbank existiert bereits. Es wird nichts überschrieben.')
    target.parent.mkdir(parents=True,exist_ok=True)
    fd,tmp=tempfile.mkstemp(prefix='.migration-',suffix='.sqlite3',dir=target.parent); os.close(fd)
    try:
        with closing(sqlite3.connect(source.as_uri()+'?mode=ro',uri=True)) as src, closing(sqlite3.connect(tmp)) as dst:
            names={x[0] for x in src.execute("SELECT name FROM sqlite_master WHERE type='table'")}
            if not {'users','records','attachments','journals','journal_lines','integrations','links','audit','sessions'}.issubset(names): raise ValueError('Keine kompatible MasterDesk-Datenbank')
            src.backup(dst)
            if dst.execute('PRAGMA integrity_check').fetchone()[0]!='ok': raise ValueError('Integritätsprüfung fehlgeschlagen')
            if dst.execute('PRAGMA foreign_key_check').fetchone(): raise ValueError('Datenbank enthält ungültige Beziehungen; Migration gestoppt')
            # Existing accounts remain; active sessions must not be carried over.
            dst.execute('DELETE FROM sessions')
            dst.commit()
            dst.execute('PRAGMA journal_mode=DELETE')
        # Exclusive creation, never replace an existing installation.
        created=False
        try:
            with open(target,'xb') as out:
                created=True
                with open(tmp,'rb') as inp:
                    shutil.copyfileobj(inp,out)
                out.flush(); os.fsync(out.fileno())
        except BaseException:
            if created: target.unlink(missing_ok=True)
            raise
    finally:
        Path(tmp).unlink(missing_ok=True)
    return target

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__); p.add_argument('source',nargs='?',help='Pfad zur bisherigen masterdesk.sqlite3'); args=p.parse_args()
    source=Path(args.source or input('Vollständiger Pfad zur bisherigen masterdesk.sqlite3: ').strip().strip('"'))
    target=Path(os.environ.get('MASTERDESK_DATA',Path(__file__).resolve().parent/'data'))/'masterdesk.sqlite3'
    try: print('Datenbank erfolgreich kopiert:',migrate(source,target)); print('Alte Installation unverändert. Neue Version starten und mit bisherigem Konto anmelden.')
    except (ValueError,OSError,sqlite3.Error) as e: p.exit(1,'Migration nicht durchgeführt: '+str(e)+'\n')
