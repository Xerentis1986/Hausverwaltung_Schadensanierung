@echo off
cd /d "%~dp0"
if not exist .venv\Scripts\python.exe (
  py -3 -m venv .venv
  if errorlevel 1 goto error
)
.venv\Scripts\python.exe -m pip install -r requirements.txt
if errorlevel 1 goto error
echo MasterDesk pro: http://127.0.0.1:8765
echo Browser selbst oeffnen. Zum Beenden Strg+C druecken.
.venv\Scripts\python.exe app.py
if errorlevel 1 goto error
exit /b 0
:error
echo Installation oder Start fehlgeschlagen. Python 3.11+ und Netzwerkzugriff fuer die Paketinstallation pruefen.
pause
exit /b 1
