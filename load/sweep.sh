#!/usr/bin/env bash
# Usage: load/sweep.sh <tag> "<targets...>" "<vu levels...>" [duration]
# Runs every target at every concurrency level, one after another, and samples SQL Server sessions.
cd "$(dirname "$0")/.."
TAG=${1:-base}; TARGETS=${2:-health}; LEVELS=${3:-"1 16 64"}; DUR=${4:-15s}
SQLCMD="/c/Program Files/Microsoft SQL Server/Client SDK/ODBC/180/Tools/Binn/SQLCMD.EXE"
OUT=load/results/${TAG}-summary.txt; : > "$OUT"
for t in $TARGETS; do
  for v in $LEVELS; do
    ( for i in $(seq 1 $(( ${DUR%s} / 3 + 3 ))); do
        "$SQLCMD" -S localhost -E -C -h -1 -W -Q "SET NOCOUNT ON; SELECT COUNT(*), SUM(CASE WHEN status='running' THEN 1 ELSE 0 END) FROM sys.dm_exec_sessions WHERE login_name='laravel_user'" 2>/dev/null | tr -s ' ' ',' ; sleep 2
      done > load/results/${TAG}-${t}-${v}vu.sessions.csv ) &
    SAMPLER=$!
    tools/k6/k6.exe run -q -e TARGET=$t -e VUS=$v -e DURATION=$DUR -e TAG=$TAG load/endpoint.js 2>&1 | grep -E " VU " | tee -a "$OUT"
    wait $SAMPLER 2>/dev/null
    sleep 2
  done
done
echo "SWEEP DONE" >> "$OUT"
