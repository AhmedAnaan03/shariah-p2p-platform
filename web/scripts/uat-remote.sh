#!/usr/bin/env bash
# A remote UAT session over a Cloudflare quick tunnel (docs/uat/UAT-GUIDE.md, "Remote session").
#
#   composer run uat:remote        start: build, open the tunnel, start the app, print the link
#   composer run uat:remote -- --email=tester@example.com
#                                  the same, but only that address gets in: Cloudflare asks the
#                                  visitor for their email and a one-time PIN before the app
#                                  (cloudflared's --allowed-mail; a comma-separated list or
#                                  *@domain also works)
#   composer run uat:remote-stop   stop it from another terminal (or press Ctrl+C in this one)
#
# Start backs up web/.env to .env.before-tunnel, builds the front end, opens
# `cloudflared tunnel --url http://localhost:8000` and puts its random https://….trycloudflare.com
# address in APP_URL, with USE_BUILT_ASSETS=true (the CSP on), SESSION_SECURE_COOKIE=true and
# APP_DEBUG=false (a public link never shows a stack trace). It then starts the app as
# `composer run dev` does (web server, queue, scheduler, risk service), keeps the Mac awake with
# caffeinate, checks the app through the public link and prints the link.
#
# Laravel sees the tunnel's requests as HTTPS without any change: cloudflared connects from this
# machine and sends X-Forwarded-Proto: https, and bootstrap/app.php trusts proxies on 127.0.0.1
# and ::1 (PB-44).
#
# Stopping (Ctrl+C, the stop command, the tunnel or the app ending, or a step failing partway)
# always runs one cleanup (Ctrl+C takes effect at the end of the step under way, so nothing is
# left half started): close the tunnel first, stop the app and caffeinate, restore .env from
# the backup, and rebuild for local use. If this script itself was killed, the stop command does
# the same cleanup from the state file it left behind.
#
# macOS only (caffeinate, lsof); bash 3.2 is enough.

set -u

cd "$(dirname "$0")/.." || exit 1

ENV_FILE=.env
BACKUP=.env.before-tunnel
LOGS=storage/logs
STATE=$LOGS/uat-remote.state
TUNNEL_LOG=$LOGS/uat-remote-tunnel.log
APP_LOG=$LOGS/uat-remote-app.log
BUILD_LOG=$LOGS/uat-remote-build.log
LOCAL=http://127.0.0.1:8000
TUNNEL_CMD="cloudflared tunnel --no-autoupdate --url http://localhost:8000"
# Any tunnel this script started, with or without --allowed-mail (for pkill -f).
TUNNEL_MATCH="^$TUNNEL_CMD( --allowed-mail [^ ]+)?\$"
EMAIL=""
PORTS="8000 5001 5173"

CLEANED=0

say() { printf '%s\n' "$*" 2>/dev/null || true; }
fail() { say ""; say "Stopped: $*"; exit 1; }

state_set() { # KEY VALUE: one line per key
    local tmp
    tmp=$(mktemp "$LOGS/uat-remote.XXXXXX") || return
    { grep -v "^$1=" "$STATE" 2>/dev/null; printf '%s=%s\n' "$1" "$2"; } > "$tmp"
    mv -f "$tmp" "$STATE"
}
state_get() { grep "^$1=" "$STATE" 2>/dev/null | tail -n 1 | cut -d= -f2-; }

env_set() { # KEY VALUE: replace the line, or add it; keeps .env's permissions
    local tmp
    tmp=$(mktemp "$LOGS/uat-remote.XXXXXX") || fail "can't write a temporary file in $LOGS."
    awk -v k="$1" -v v="$2" '
        index($0, k "=") == 1 { print k "=" v; done = 1; next }
        { print }
        END { if (!done) print k "=" v }
    ' "$ENV_FILE" > "$tmp" && cat "$tmp" > "$ENV_FILE"
    rm -f "$tmp"
}

# Start a long-running process in its own session, away from this terminal: Ctrl+C or closing the
# terminal reaches only this script (and whatever short step it is running), and the script then
# stops these in order. perl comes with macOS, which has no setsid command. `disown` after each one
# keeps bash from printing "Terminated" when cleanup stops it.
detach() { perl -MPOSIX -e 'POSIX::setsid(); exec @ARGV or die "cannot run $ARGV[0]\n"' -- "$@"; }

alive() { [ -n "${1:-}" ] && kill -0 "$1" 2>/dev/null; }

descendants() { # every process below a pid, children first
    local child
    for child in $(pgrep -P "$1" 2>/dev/null); do
        descendants "$child"
        echo "$child"
    done
}

# Only signal a recorded pid if it is still the kind of process we started (pids get reused).
ours() { ps -o command= -p "$1" 2>/dev/null | grep -Eq "$2"; }

stop_pids() { # PATTERN PID...: TERM, wait up to 10 s, then KILL what is left
    local pattern=$1 pid left="" still i
    shift
    for pid in "$@"; do
        if alive "$pid" && ours "$pid" "$pattern"; then
            kill -TERM "$pid" 2>/dev/null
            left="$left $pid"
        fi
    done
    for i in $(seq 1 20); do
        still=""
        for pid in $left; do alive "$pid" && still="$still $pid"; done
        [ -z "$still" ] && return 0
        left=$still
        sleep 0.5
    done
    for pid in $left; do kill -KILL "$pid" 2>/dev/null; done
    return 0
}

APP_PATTERN='artisan|multiplex|npm|node|vite|php|flask|[Pp]ython|sleep|sh -c'

# `php artisan dev` hands over to the dev runner (npm exec, then node's multiplex). The process the
# script started can be gone a moment later, the runner can move to a process group of its own,
# and it gives every process it starts a group of its own too. So the app is found by the
# runner's command line (--inline is how this script starts it, as the terminal isn't its output),
# and everything below it is collected before anything is stopped: once a parent has gone, its
# children can no longer be traced back to it.
RUNNER='multiplex --title artisan dev .*--inline'
runners() { pgrep -u "$(id -u)" -f "$RUNNER" 2> /dev/null; }

app_pids() { # the start command, the runner and everything below them
    local pid
    for pid in $(state_get APP_PID) $(runners); do
        alive "$pid" || continue
        echo "$pid"
        descendants "$pid"
    done
}

stop_app() {
    # shellcheck disable=SC2046
    stop_pids "$APP_PATTERN" $(app_pids) $(state_get APP_TREE | tr ',' ' ')
}

cleanup() {
    [ "$CLEANED" = 1 ] && return
    CLEANED=1
    # Nothing interrupts the restore: not a second Ctrl+C, not a closed terminal.
    trap '' INT TERM HUP PIPE
    say ""
    say "Stopping the remote session..."

    stop_pids 'cloudflared' "$(state_get TUNNEL_PID)"
    # The public link closes whatever else happened: also stop any tunnel this script's command
    # started that the state file doesn't name (one started just before a Ctrl+C, say).
    pkill -KILL -f "$TUNNEL_MATCH" 2> /dev/null
    say "  tunnel closed"
    stop_app && say "  app stopped"
    stop_pids 'caffeinate' "$(state_get CAFFEINATE_PID)" && say "  caffeinate stopped"

    if [ -f "$BACKUP" ]; then
        mv -f "$BACKUP" "$ENV_FILE" && say "  .env restored from $BACKUP"
        php artisan config:clear > /dev/null 2>&1
        say "  rebuilding the front end for local use (about a minute)..."
        if npm run build > "$BUILD_LOG" 2>&1; then
            say "  rebuilt"
        else
            say "  the rebuild failed: see web/$BUILD_LOG, then run npm run build"
        fi
    fi
    rm -f "$STATE"
    say ""
    say "Done. The link no longer works. For local work, start composer run dev again."
}

# Ctrl+C, the stop command or a closed terminal only asks to stop: the script stops at the next
# safe point (check_stop), never between starting a process and saving its pid, and not while the
# app is half started. A deliberate stop is a normal end, so it exits 0; the EXIT trap cleans up.
STOP=0
on_signal() {
    [ "$STOP" = 1 ] && return
    STOP=1
    say ""
    say "Stopping after the current step..."
}
check_stop() { [ "$STOP" = 1 ] && exit 0; return 0; }

port_in_use() { lsof -nP -iTCP:"$1" -sTCP:LISTEN -t > /dev/null 2>&1; }

# Through the public link, as a tester's browser would reach it. curl asks Cloudflare's DNS over
# HTTPS directly, so a lookup made before the new name exists isn't cached by macOS as "no such
# host" (which would also break the link in this Mac's own browser for a while).
public_curl() { curl --silent --max-time 15 --doh-url https://1.1.1.1/dns-query "$@"; }

# The app's own answer, as the tester's browser gets it: the CSP on (built assets), HTTPS seen by
# Laravel (HSTS is sent only then), every cookie Secure, and no http:// links to the tunnel.
check_app_headers() { # URL HEADERS PAGE
    local url=$1 headers=$2 page=$3
    printf '%s\n' "$headers" | grep -qi '^content-security-policy:' \
        || fail "no Content-Security-Policy through the tunnel: the built assets aren't in use."
    printf '%s\n' "$headers" | grep -qi '^strict-transport-security:' \
        || fail "Laravel didn't see the request as HTTPS (no Strict-Transport-Security)."
    printf '%s\n' "$headers" | grep -i '^set-cookie:' | grep -vqi 'secure' \
        && fail "a cookie was sent without Secure."
    printf '%s\n' "$headers" | grep -i '^set-cookie:' | grep -qi 'secure' \
        || fail "no session cookie came back through the tunnel."
    printf '%s' "$page" | grep -q "http://${url#https://}" \
        && fail "the page links to http:// addresses, not https://."
    return 0
}

check_public() {
    local url=$1 code="" i headers page
    say "Checking the app through the public link (can take a minute)..."
    for i in $(seq 1 30); do
        check_stop
        code=$(public_curl -o /dev/null -w '%{http_code}' "$url/login")
        [ "$code" = 200 ] && break
        sleep 3
    done
    check_stop
    if [ "$code" = 200 ]; then
        headers=$(public_curl -D - -o /dev/null "$url/login" | tr -d '\r')
        page=$(public_curl "$url/login")
        check_app_headers "$url" "$headers" "$page"
        say "  HTTPS seen by Laravel, Secure cookies, CSP on: ok"
    else
        say "  Warning: couldn't reach the link from this Mac yet (DNS can take a few minutes)."
        say "  Open it in a private window before sending it."
    fi
}

# --email: the public link must not show the app before the PIN. The app's own headers are then
# checked the way cloudflared reaches it (from this Mac, over HTTPS, for the tunnel's host name).
check_protected() {
    local url=$1 code="" page="" i host=${1#https://}
    say "Checking that the link asks for the email PIN first (can take a minute)..."
    for i in $(seq 1 30); do
        check_stop
        code=$(public_curl -o /dev/null -w '%{http_code}' "$url/login")
        case "$code" in 2??|3??|401|403) break ;; esac
        sleep 3
    done
    check_stop
    case "$code" in
        2??|3??|401|403)
            page=$(public_curl -L "$url/login")
            printf '%s' "$page" | grep -q 'data-page=' \
                && fail "the link shows the app without asking for the email PIN (--allowed-mail had no effect)."
            say "  the link asks for the email PIN first: ok (status $code)" ;;
        *)
            say "  Warning: couldn't reach the link from this Mac yet (DNS can take a few minutes)."
            say "  Open it in a private window before sending it." ;;
    esac
    check_app_headers "$url" \
        "$(curl -s -D - -o /dev/null --max-time 10 -H "Host: $host" -H 'X-Forwarded-Proto: https' "$LOCAL/login" | tr -d '\r')" \
        "$(curl -s --max-time 10 -H "Host: $host" -H 'X-Forwarded-Proto: https' "$LOCAL/login")"
    say "  HTTPS seen by Laravel, Secure cookies, CSP on (checked from this Mac): ok"
}

# --email=ADDRESS[,ADDRESS...]: each an address or *@domain, as cloudflared's --allowed-mail takes.
parse_start_args() {
    local arg one
    for arg in "$@"; do
        case "$arg" in
            --email=*) EMAIL=${arg#--email=} ;;
            *) fail "unknown option $arg. Usage: composer run uat:remote [-- --email=tester@example.com]" ;;
        esac
    done
    [ -n "$EMAIL" ] || return 0
    case "$EMAIL" in *" "*) fail "--email takes addresses separated by commas, without spaces." ;; esac
    for one in $(printf '%s' "$EMAIL" | tr ',' ' '); do
        printf '%s' "$one" | grep -Eq '^([A-Za-z0-9._%+-]+|\*)@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$' \
            || fail "\"$one\" isn't an email address (or *@domain)."
    done
    TUNNEL_CMD="$TUNNEL_CMD --allowed-mail $EMAIL"
}

start() {
    parse_start_args "$@"
    command -v cloudflared > /dev/null || fail "cloudflared isn't installed. Install it with: brew install cloudflared"
    command -v caffeinate > /dev/null || fail "caffeinate isn't available (it comes with macOS)."
    [ -f "$ENV_FILE" ] || fail "web/.env doesn't exist."
    if [ -f "$BACKUP" ] || [ -f "$STATE" ]; then
        if alive "$(state_get MAIN_PID)"; then
            fail "a remote session is already running. Stop it first: composer run uat:remote-stop"
        fi
        fail "the last remote session didn't finish restoring web/.env. Run composer run uat:remote-stop first."
    fi
    local port
    for port in $PORTS; do
        if port_in_use "$port"; then
            fail "port $port is in use. Stop composer run dev first (Ctrl+C in its terminal), then run this again."
        fi
    done

    say "================================================================================"
    say " Remote UAT session over a Cloudflare quick tunnel"
    say ""
    say " - The link is public while this runs, and the passwords are shared:"
    say "   send the link only to the tester."
    if [ -n "$EMAIL" ]; then
        say " - Only $EMAIL can open it: Cloudflare sends a one-time PIN"
        say "   to that address before the app appears."
    fi
    say " - Stop the tunnel as soon as the session ends: Ctrl+C here, or"
    say "   composer run uat:remote-stop in another terminal."
    say " - Before each new tester: php artisan demo:reset, then"
    say "   php artisan demo:make-credit-report --uat."
    say "================================================================================"
    say ""

    trap on_signal INT TERM HUP
    trap cleanup EXIT
    : > "$STATE"
    state_set MAIN_PID $$

    cp -p "$ENV_FILE" "$BACKUP" || fail "couldn't back up web/.env."
    say "web/.env backed up to web/$BACKUP"
    check_stop

    say "Building the front end (about a minute)..."
    npm run build > "$BUILD_LOG" 2>&1 || { check_stop; tail -n 20 "$BUILD_LOG"; fail "npm run build failed (web/$BUILD_LOG)."; }
    check_stop
    env_set USE_BUILT_ASSETS true

    say "Opening the tunnel..."
    detach $TUNNEL_CMD > "$TUNNEL_LOG" 2>&1 &
    state_set TUNNEL_PID $!
    disown
    local url="" i
    for i in $(seq 1 60); do
        check_stop
        url=$(grep -Eo 'https://[a-z0-9-]+\.trycloudflare\.com' "$TUNNEL_LOG" | grep -v '//api\.' | head -n 1)
        [ -n "$url" ] && break
        alive "$(state_get TUNNEL_PID)" || break
        sleep 1
    done
    check_stop
    if [ -z "$url" ]; then
        grep -q 'status 429' "$TUNNEL_LOG" \
            && fail "Cloudflare is limiting new quick tunnels from this network (status 429). Wait 10 to 15 minutes, then run this again."
        tail -n 20 "$TUNNEL_LOG"
        fail "cloudflared didn't give an address (web/$TUNNEL_LOG)."
    fi

    env_set APP_URL "$url"
    env_set SESSION_SECURE_COOKIE true
    env_set APP_DEBUG false
    php artisan config:clear > /dev/null 2>&1

    say "Starting the app (web server, queue, scheduler, risk service)..."
    detach php artisan dev --inline > "$APP_LOG" 2>&1 &
    state_set APP_PID $!
    disown
    # No check_stop until the app is up: stopping it half started can leave processes behind.
    for i in $(seq 1 60); do
        [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$LOCAL/up")" = 200 ] && break
        alive "$(state_get APP_PID)" || [ -n "$(runners)" ] || break
        sleep 1
    done
    [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 "$LOCAL/up")" = 200 ] \
        || { check_stop; tail -n 20 "$APP_LOG"; fail "the app didn't start (web/$APP_LOG)."; }
    check_stop
    for i in $(seq 1 30); do
        check_stop
        curl -s --max-time 3 http://127.0.0.1:5001/health | grep -q '"ok"' && break
        sleep 1
    done
    curl -s --max-time 3 http://127.0.0.1:5001/health | grep -q '"ok"' \
        || say "Warning: the risk service isn't answering yet, so new requests stay unscored (web/$APP_LOG)."

    detach caffeinate -ims -w $$ > /dev/null 2>&1 &
    state_set CAFFEINATE_PID $!
    disown
    check_stop

    if [ -n "$EMAIL" ]; then
        check_protected "$url"
    else
        check_public "$url"
    fi

    say ""
    say "================================================================================"
    say " Public link (send it only to the tester):"
    say ""
    say "     $url"
    say ""
    say " Stop: Ctrl+C here, or composer run uat:remote-stop in another terminal."
    say " Logs: web/$APP_LOG, web/$TUNNEL_LOG"
    say "================================================================================"

    # Keep running until stopped; if the tunnel or the app ends, clean up and say so.
    while true; do
        sleep 5 &
        wait $! 2> /dev/null
        check_stop
        if ! alive "$(state_get TUNNEL_PID)"; then
            say ""
            say "The tunnel closed. Run composer run uat:remote again and send the tester the new link."
            exit 1
        fi
        if [ -z "$(runners)" ]; then
            say ""
            say "The app stopped (web/$APP_LOG). Run composer run uat:remote again and send the new link."
            exit 1
        fi
        # Keep the process list current, so the stop command can still find every process if
        # this script is killed.
        state_set APP_TREE "$(app_pids | tr '\n' ',')"
    done
}

stop() {
    local main
    main=$(state_get MAIN_PID)
    if alive "$main" && ours "$main" 'uat-remote\.sh'; then
        say "Stopping the remote session (it restores web/.env and rebuilds)..."
        kill -TERM "$main"
        while alive "$main"; do sleep 1; done
        say "Done."
    elif [ -f "$STATE" ] || [ -f "$BACKUP" ]; then
        # The session's script is gone (killed, or the terminal closed): clean up from here.
        cleanup
    else
        say "No remote session is running."
    fi
}

case "${1:-}" in
    start) shift; start "$@" ;;
    stop) stop ;;
    *) say "Usage: $0 start|stop"; exit 2 ;;
esac
