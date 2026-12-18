# Shared helpers for the end-to-end suites. Sourced by each suite with its name:
#   . "$(dirname "$0")/lib.sh" <suite-name>
# The environment (BASE_URL, WORK_DIR, DB_*, STORAGE, ROOT, SMTP_*) comes from tests/run.sh.
: "${BASE_URL:?Run the suites through tests/run.sh}"
B=$BASE_URL
W=$WORK_DIR/$1; rm -rf "$W"; mkdir -p "$W"
SQL(){ docker exec -i "$DB_CONTAINER" mysql -uroot -p"$DB_ROOT_PASSWORD" -N "$DB_NAME" -e "$1" 2>/dev/null; }
PASS=0; FAIL=0
# ok NAME RESULT [DETAIL]: RESULT must be "1" to pass; DETAIL is printed on failure.
ok(){ if [ "$2" = "1" ]; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1 ${3:-}"; fi; }
# Each JAR name is one browser (cookie file). token fetches a page and returns its CSRF token.
token(){ curl -s -c $W/$1 -b $W/$1 "$B$2" -o $W/page.html; grep -o 'name="_csrf" value="[a-f0-9]*' $W/page.html | head -1 | sed 's/.*value="//'; }
# post JAR PATH DATA... (urlencoded) and mpost JAR PATH FIELDS... (multipart); both print "code redirect".
post(){ jar=$1; path=$2; shift 2; t=$(token $jar $path); curl -s -c $W/$jar -b $W/$jar -o $W/resp.html -w '%{http_code} %{redirect_url}' --data-urlencode "_csrf=$t" "$@" "$B$path"; }
mpost(){ jar=$1; path=$2; shift 2; t=$(token $jar $path); curl -s -c $W/$jar -b $W/$jar -o $W/resp.html -w '%{http_code} %{redirect_url}' --form-string "_csrf=$t" "$@" "$B$path"; }
get(){ curl -s -c $W/$1 -b $W/$1 -o $W/resp.html -w '%{http_code} %{redirect_url}' "$B$2"; }
hdr(){ curl -s -b $W/$1 -D - -o /dev/null "$B$2"; }
has(){ grep -q "$1" $W/resp.html && echo 1 || echo 0; }
hasnt(){ grep -q "$1" $W/resp.html && echo 0 || echo 1; }
login(){ post $1 /account/login --data-urlencode "login=$2" --data-urlencode "password=$3" >/dev/null; }
# A real PNG for upload tests: the demo gallery images written by bin/seed-demo-images.php.
demo_png(){ cp "$(find "$STORAGE" -name '*.png' | head -1)" "$1"; }
SQL "DELETE FROM rate_limits"
