#!/bin/bash
# Accounts, sign-in, access codes, recovery, permissions, rate limits, CSRF.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 02-accounts
# This suite inspects where sign-in redirects, so login prints the result.
login(){ post $1 /account/login --data-urlencode "login=$2" --data-urlencode "password=$3"; }

echo "== Sign-in"
r=$(get anon /admin/permissions); ok "signed-out admin page redirects to login" $([[ $r == "302 "*"/account/login" ]] && echo 1) "$r"
r=$(curl -s -c $W/anon -b $W/anon -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode "_csrf=$(grep -o 'name="_csrf" value="[a-f0-9]*' <(curl -s -c $W/anon -b $W/anon $B/account/login) | sed 's/.*value="//')" --data-urlencode "login=ADMIN@demo.test" --data-urlencode "password=DemoPass-2026!" $B/account/login)
ok "admin login (mixed-case email) returns to intended page" $([[ $r == "302 "*"/admin/permissions" ]] && echo 1) "$r"
r=$(login admin admin@demo.test 'DemoPass-2026!'); ok "admin login lands on studio overview" $([[ $r == *"/admin/dashboard" ]] && echo 1) "$r"
r=$(get admin /admin/dashboard); ok "overview renders" $(has 'Studio overview')
r=$(login x client@demo.test wrong-password); ok "wrong password rejected generically" $(has 'do not match')
r=$(login x nobody@demo.test wrong-password); ok "unknown account gets the same message" $(has 'do not match')
r=$(login phone 0711000001 'DemoPass-2026!'); ok "client can sign in with local phone format" $([[ $r == *"/account/dashboard" ]] && echo 1) "$r"

echo "== Create client and onboard with access code"
r=$(post admin '/admin/accounts/new?type=client' -d type=client --data-urlencode "company_name=Kilima Bakery" --data-urlencode "contact_name=Wairimu Njeri" -d phone=0722000111 -d email=)
ok "client created, redirected to access codes" $([[ $r == "302 "*"/admin/access-codes?user="* ]] && echo 1) "$r"
NEWID=$(echo "$r" | sed 's/.*user=//')
r=$(post admin '/admin/accounts/new?type=client' -d type=client --data-urlencode "company_name=Dup Co" --data-urlencode "contact_name=X" -d phone=+254722000111)
ok "duplicate phone (other format) rejected" $(has 'already uses this phone')
r=$(post admin '/admin/accounts/new?type=client' -d type=client --data-urlencode "company_name=" --data-urlencode "contact_name=" -d phone=)
ok "empty form shows field errors" $(has 'is-invalid')
r=$(post admin "/admin/access-codes?user=$NEWID" -d user_id=$NEWID -d action=issue --data-urlencode "reason=New client onboarding")
r=$(get admin "/admin/access-codes?user=$NEWID"); CODE=$(grep -o 'aria-label="Access code">[0-9 ]*' $W/resp.html | sed 's/.*>//; s/ //g')
ok "issued code shown once (6 digits)" $([[ $CODE =~ ^[0-9]{6}$ ]] && echo 1) "$CODE"
r=$(get admin "/admin/access-codes?user=$NEWID"); ok "code not shown again on refresh" $([ "$(has 'aria-label="Access code"')" = 0 ] && echo 1)
ok "code stored only as HMAC" $([ "$(SQL "SELECT COUNT(*) FROM otp_codes WHERE code_hash = '$CODE' OR code_hash = SHA2('$CODE',256)")" = 0 ] && echo 1)
r=$(get newclient /account/set-password); ok "set-password unreachable without a code" $([[ $r == *"/account/access-code" ]] && echo 1) "$r"
WRONG=$(printf '%06d' $(( (10#$CODE + 1) % 1000000 )))
r=$(post newclient /account/access-code -d login=0722000111 -d code=$WRONG); ok "wrong code rejected" $(has 'not valid')
r=$(post newclient /account/access-code -d login=0722000111 -d code=$CODE); ok "correct code accepted" $([[ $r == *"/account/set-password" ]] && echo 1) "$r"
r=$(post newclient /account/set-password -d password=short -d confirm_password=short); ok "short password rejected" $(has 'at least 12')
r=$(post newclient /account/set-password -d password=correct-horse-battery -d confirm_password=correct-horse-batterY); ok "mismatch rejected" $(has 'do not match')
r=$(post newclient /account/set-password -d password=correct-horse-battery -d confirm_password=correct-horse-battery); ok "password set, lands on client dashboard" $([[ $r == *"/account/dashboard" ]] && echo 1) "$r"
r=$(get newclient /account/dashboard); ok "client dashboard greets the client" $(has 'Welcome, Wairimu')
ok "account now active" $([ "$(SQL "SELECT status FROM users WHERE id=$NEWID")" = active ] && echo 1)
r=$(post reuse /account/access-code -d login=0722000111 -d code=$CODE); ok "used code cannot be reused" $(has 'not valid')
r=$(get newclient /admin/dashboard); ok "client blocked from studio area (403)" $([[ $r == "403 "* ]] && echo 1) "$r"
r=$(login fresh 0722000111 correct-horse-battery); ok "client signs in with new password" $([[ $r == *"/account/dashboard" ]] && echo 1) "$r"
r=$(post newclient /account/dashboard); r=$(post newclient /account/logout); ok "logout" $([[ $r == *"/account/login" ]] && echo 1) "$r"
r=$(get newclient /account/dashboard); ok "after logout dashboard needs sign-in" $([[ $r == *"/account/login" ]] && echo 1) "$r"

echo "== Designer permissions"
r=$(login designer designer@demo.test 'DemoPass-2026!'); r=$(get designer /admin/dashboard); ok "designer sees own permissions" $(has 'Prepare, revise and send quotations')
for p in /admin/accounts /admin/permissions /admin/access-codes /admin/accounts/new; do r=$(get designer $p); ok "designer blocked from $p" $([[ $r == "403 "* ]] && echo 1) "$r"; done
r=$(curl -s -b $W/designer -o /dev/null -w '%{http_code}' --data-urlencode "_csrf=$(token designer /admin/dashboard)" -d designer_id=2 -d 'permissions[]=manage_payments' $B/admin/permissions); ok "designer cannot POST permission changes" $([ "$r" = 403 ] && echo 1) "$r"
r=$(post admin /admin/permissions -d designer_id=3 -d 'permissions[]=manage_payments' -d 'permissions[]=moderate_reviews' -d 'permissions[]=not_a_permission')
ok "grant two permissions to viewer designer" $([ "$(SQL "SELECT GROUP_CONCAT(permission ORDER BY permission) FROM user_permissions WHERE user_id=3")" = "manage_payments,moderate_reviews" ] && echo 1)
r=$(post admin /admin/permissions -d designer_id=3 -d 'permissions[]=moderate_reviews'); ok "revoke one" $([ "$(SQL "SELECT GROUP_CONCAT(permission) FROM user_permissions WHERE user_id=3")" = "moderate_reviews" ] && echo 1)
ok "grants and revokes audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action IN ('permission.granted','permission.revoked') AND entity_id=3")" = 3 ] && echo 1)
r=$(post admin /admin/permissions -d designer_id=4 -d 'permissions[]=manage_orders'); ok "cannot give permissions to a client" $([ "$(SQL "SELECT COUNT(*) FROM user_permissions WHERE user_id=4")" = 0 ] && echo 1)

echo "== Disable signs out immediately"
r=$(get designer /admin/dashboard); ok "designer session works before disable" $([[ $r == "200 "* ]] && echo 1)
r=$(post admin /admin/accounts -d user_id=2 -d action=disable -d type=designer)
r=$(get designer /admin/dashboard); ok "disabled designer signed out on next request" $([[ $r == *"/account/login" ]] && echo 1) "$r"
r=$(login designer2 designer@demo.test 'DemoPass-2026!'); ok "disabled designer cannot sign in" $(has 'not active')
r=$(post admin /admin/accounts -d user_id=1 -d action=disable -d type=designer); r=$(get admin /admin/accounts); ok "super admin cannot disable self" $(has 'cannot be disabled')
r=$(post admin /admin/accounts -d user_id=2 -d action=enable -d type=designer); ok "re-enable returns to active" $([ "$(SQL "SELECT status FROM users WHERE id=2")" = active ] && echo 1)

echo "== Recovery for an active client signs out other sessions"
SQL "DELETE FROM rate_limits"
r=$(login clientA client@demo.test 'DemoPass-2026!'); r=$(get clientA /account/dashboard); ok "client session A active" $([[ $r == "200 "* ]] && echo 1)
r=$(post admin "/admin/access-codes?user=4" -d user_id=4 -d action=issue --data-urlencode "reason=Forgot password, confirmed by phone")
r=$(get admin "/admin/access-codes?user=4"); RC=$(grep -o 'aria-label="Access code">[0-9 ]*' $W/resp.html | sed 's/.*>//; s/ //g'); ok "recovery code labelled as recovery" $(has 'password recovery')
r=$(post clientB /account/access-code -d login=client@demo.test -d code=$RC); r=$(post clientB /account/set-password -d password=new-password-for-amina -d confirm_password=new-password-for-amina)
ok "recovery sets new password" $([[ $r == *"/account/dashboard" ]] && echo 1) "$r"
r=$(get clientA /account/dashboard); ok "old session A signed out" $([[ $r == *"/account/login" ]] && echo 1) "$r"
r=$(login clientC client@demo.test 'DemoPass-2026!'); ok "old password no longer works" $(has 'do not match')

echo "== Code limits"
SQL "DELETE FROM rate_limits"
r=$(post admin "/admin/access-codes?user=5" -d user_id=5 -d action=issue); r=$(get admin "/admin/access-codes?user=5"); BC=$(grep -o 'aria-label="Access code">[0-9 ]*' $W/resp.html | sed 's/.*>//; s/ //g')
BW=$(printf '%06d' $(( (10#$BC + 7) % 1000000 )))
for i in 1 2 3 4 5; do post burn /account/access-code -d login=+254711000002 -d code=$BW >/dev/null; done
r=$(post burn /account/access-code -d login=+254711000002 -d code=$BC); ok "code burned after 5 wrong attempts" $(has 'not valid')
r=$(get admin "/admin/access-codes?user=5"); ok "history shows too many attempts" $(has 'Too many attempts')
SQL "DELETE FROM rate_limits"
r=$(post admin "/admin/access-codes?user=5" -d user_id=5 -d action=issue); r=$(get admin "/admin/access-codes?user=5"); EC=$(grep -o 'aria-label="Access code">[0-9 ]*' $W/resp.html | sed 's/.*>//; s/ //g')
SQL "UPDATE otp_codes SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE user_id=5 AND consumed_at IS NULL AND revoked_at IS NULL"
r=$(post exp /account/access-code -d login=+254711000002 -d code=$EC); ok "expired code rejected" $(has 'not valid')
r=$(post admin "/admin/access-codes?user=5" -d user_id=5 -d action=issue); r=$(get admin "/admin/access-codes?user=5"); DC=$(grep -o 'aria-label="Access code">[0-9 ]*' $W/resp.html | sed 's/.*>//; s/ //g')
r=$(post admin /admin/accounts -d user_id=5 -d action=disable -d type=client)
r=$(post dis /account/access-code -d login=+254711000002 -d code=$DC); ok "code for a disabled account rejected" $(has 'not valid')
ok "disabling revoked the open code" $([ "$(SQL "SELECT COUNT(*) FROM otp_codes WHERE user_id=5 AND consumed_at IS NULL AND revoked_at IS NULL")" = 0 ] && echo 1)
r=$(get admin "/admin/access-codes?user=5"); ok "no issue form for disabled account" $(has 'Enable it on the Accounts page')
r=$(post admin "/admin/access-codes?user=1" -d user_id=1 -d action=issue); r=$(get admin "/admin/access-codes?user=1"); ok "no codes for the Super Administrator" $(has 'Access codes can be issued to client and designer accounts only')

echo "== Rate limits"
SQL "DELETE FROM rate_limits"
for i in 1 2 3 4 5; do login rl client@demo.test wrong >/dev/null; done
r=$(login rl client@demo.test new-password-for-amina); ok "6th login for an account blocked even with right password" $(has 'Too many sign-in attempts')
SQL "DELETE FROM rate_limits"
for i in $(seq 1 10); do post rl2 /account/access-code -d login=nobody@demo.test -d code=000000 >/dev/null; done
r=$(post rl2 /account/access-code -d login=nobody@demo.test -d code=000000); ok "11th code attempt from one IP blocked" $(has 'Too many attempts')

echo "== CSRF on admin forms"
r=$(curl -s -b $W/admin -o /dev/null -w '%{http_code}' -d user_id=4 -d action=disable $B/admin/accounts); ok "admin POST without token refused" $([ "$r" = 403 ] && echo 1) "$r"
ok "client 4 still active" $([ "$(SQL "SELECT status FROM users WHERE id=4")" = active ] && echo 1)

echo "== Audit trail"
SQL "SELECT action, COUNT(*) FROM audit_log GROUP BY action ORDER BY action"
echo; echo "RESULT: $PASS passed, $FAIL failed"
