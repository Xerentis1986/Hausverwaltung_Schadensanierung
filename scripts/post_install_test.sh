#!/usr/bin/env bash
# Post-Install Tests (Linux/macOS) – im Projektroot ausführen
# Im Browser (auch bei gesperrtem install/): /system_check.php
cd "$(dirname "$0")/.." || exit 1
php install/tests/run_tests.php
exit $?
