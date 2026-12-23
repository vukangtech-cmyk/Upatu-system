#!/usr/bin/env bash
# Endesha test zote: bash backend/tests/run-all.sh
set -e
cd "$(dirname "$0")"
for t in RotationTest.php AzamPayGatewayTest.php SlotProcessorTest.php; do
  echo "== $t"
  php "$t" | tail -1
done
echo "TEST ZOTE ZIMEPITA"
