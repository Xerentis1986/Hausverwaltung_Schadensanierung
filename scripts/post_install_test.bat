@echo off
REM Post-Install Tests (Windows) – im Projektroot ausfuehren
REM Im Browser (auch bei gesperrtem install/): /system_check.php
cd /d "%~dp0.."
php install\tests\run_tests.php
exit /b %ERRORLEVEL%
