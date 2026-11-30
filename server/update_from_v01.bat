@echo off
cd /d "%~dp0"
echo Beide MasterDesk-Server muessen beendet sein.
echo Die alte Datenbank bleibt unveraendert. Keine bestehende Zieldatenbank wird ueberschrieben.
py -3 migrate_from_v01.py
if errorlevel 1 echo Migration fehlgeschlagen. Die bisherige Installation nicht loeschen.
pause
