#!/usr/bin/env bash
# Quick API check against a running copy: BASE=https://sitelog.example.com tests/smoke.sh
set -u
B="${BASE:-http://127.0.0.1:8099}"
pass=0; failn=0
check() { if [ "$2" = "$3" ]; then echo "ok   $1"; pass=$((pass+1)); else echo "FAIL $1 (got $2, want $3)"; failn=$((failn+1)); fi; }
check "api answers"              "$(curl -s -o /dev/null -w '%{http_code}' "$B/api/")" 200
check "records need sign-in"     "$(curl -s -o /dev/null -w '%{http_code}' "$B/api/?r=jobs")" 401
check "files need sign-in"       "$(curl -s -o /dev/null -w '%{http_code}' "$B/api/?r=files/abc")" 401
check "writes need app header"   "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$B/api/?r=auth/login")" 403
check "app code not served"      "$(curl -s -o /dev/null -w '%{http_code}' "$B/app/bootstrap.php" | grep -qE '^(403|404)$' && echo blocked)" blocked
check "data not served"          "$(curl -s -o /dev/null -w '%{http_code}' "$B/data/sitelog.sqlite" | grep -qE '^(403|404)$' && echo blocked)" blocked
check "config not served"        "$(curl -s "$B/config.php" | grep -q data_dir && echo exposed || echo blocked)" blocked
echo "$pass passed, $failn failed"; [ "$failn" = 0 ]
