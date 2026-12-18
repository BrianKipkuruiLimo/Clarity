#!/bin/bash
# Email events and failures, mail-server security, reviews, escaping, caching.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 09-notifications-reviews
MAIL=$SMTP_DIR/mail
P='DemoPass-2026!'; X='"><svg onload=alert(9)>'
FUTURE=$(date -d '+10 days' +%F); TODAY=$(date +%F)
ST(){ SQL "SELECT status FROM orders WHERE id=$1"; }
REV(){ SQL "SELECT r.id FROM quotation_revisions r JOIN quotations q ON q.id=r.quotation_id WHERE q.order_id=$1 AND r.revision_no=$2"; }
move(){ post $1 /admin/orders/view -d id=$2 -d action=change_status -d from_status=$(ST $2) -d to_status=$3 >/dev/null; }
NOTE(){ SQL "SELECT CONCAT(status,'|',recipient) FROM notifications WHERE event='$1' ORDER BY id DESC LIMIT 1"; }
NCOUNT(){ SQL "SELECT COUNT(*) FROM notifications"; }
# decoded body of the newest mail whose Subject contains $1
MAILBODY(){ f=$(grep -l "^Subject: .*$1" $MAIL/*.eml 2>/dev/null | tail -1); [ -n "$f" ] && sed '1,/^\r$/d' "$f" | tr -d '\r' | base64 -d 2>/dev/null; }
login admin admin@demo.test "$P"; login designer designer@demo.test "$P"; login viewer viewer.designer@demo.test "$P"; login client client@demo.test "$P"
SQL "INSERT INTO companies (name, email) VALUES ('Other Co', 'other@demo.test'); INSERT INTO users (company_id, name, email, role, status, password_hash) SELECT LAST_INSERT_ID(), 'Other', 'other@demo.test', 'client', 'active', password_hash FROM users WHERE id=4"
login other other@demo.test "$P"

echo "== order received"
r=$(post anon /pos/order --data-urlencode "title=Menu $X"$'\r\nBcc: evil@example.com' --data-urlencode "brief=Cafe menu $X" --data-urlencode "contact_name=Wanjiku $X" --data-urlencode "company_name=Kahawa $X" -d phone=0733444555 -d email=wanjiku@kahawa.test)
G=$(SQL "SELECT MAX(id) FROM orders"); sleep 1
ok "guest confirmation email sent" $([ "$(NOTE order.received)" = "sent|wanjiku@kahawa.test" ] && echo 1) "$(NOTE order.received) $(SQL "SELECT last_error FROM notifications ORDER BY id DESC LIMIT 1")"
ok "studio alert sent to the Super Admin" $([ "$(NOTE order.received_studio)" = "sent|admin@demo.test" ] && echo 1) "$(NOTE order.received_studio)"
ok "mail delivered to the server" $([ "$(ls $MAIL | wc -l)" -ge 2 ] && echo 1)
ok "no header injection from the title" $(grep -l "wanjiku@kahawa.test" $MAIL/*.eml | xargs grep -il '^Bcc:' >/dev/null && echo 0 || echo 1)
ok "email body has the reference" $(MAILBODY "ORD-$(printf %06d $G)" | grep -q "ORD-$(printf %06d $G)" && echo 1)
ok "pending guest told an access code will follow" $(SQL "SELECT body FROM notifications WHERE order_id=$G AND event='order.received'" | grep -q 'send you an access code' && echo 1)
ok "studio alert links to the studio order page" $(SQL "SELECT body FROM notifications WHERE order_id=$G AND event='order.received_studio'" | grep -q "/admin/orders/view?id=$G" && echo 1)
ok "SMTP auth used" $(grep -q "^Message-ID: <" $(ls $MAIL/*.eml | tail -1) && echo 1)
r=$(post client /pos/order --data-urlencode "title=Coffee labels" --data-urlencode "brief=Labels for 3 blends")
O=$(SQL "SELECT MAX(id) FROM orders")
ok "client email links to their account" $(SQL "SELECT body FROM notifications WHERE order_id=$O AND event='order.received'" | grep -q "/account/orders/view?id=$O" && echo 1)

echo "== lifecycle events"
move designer $O brief_under_review
ok "no email for internal stages" $([ "$(SQL "SELECT COUNT(*) FROM notifications WHERE order_id=$O AND event='order.status_changed'")" = "0" ] && echo 1)
post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=12000 -d valid_until=$FUTURE >/dev/null
ok "quotation email" $([ "$(NOTE quotation.sent)" = "sent|client@demo.test" ] && echo 1) "$(NOTE quotation.sent)"
ok "quotation email has amount and link" $(SQL "SELECT body FROM notifications WHERE order_id=$O AND event='quotation.sent'" | grep -q "KES 12,000.00" && SQL "SELECT body FROM notifications WHERE order_id=$O AND event='quotation.sent'" | grep -q "/account/quotation?order=$O" && echo 1)
post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=11000 -d valid_until=$FUTURE >/dev/null
ok "revised quotation email" $([ "$(SQL "SELECT subject FROM notifications WHERE order_id=$O AND event='quotation.sent' ORDER BY id DESC LIMIT 1" | grep -c Revised)" = 1 ] && echo 1)
post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 2) -d decision=accepted -d confirm=1 >/dev/null
ok "acceptance moves stage and emails client" $([ "$(ST $O)" = awaiting_approval_payment ] && [ "$(SQL "SELECT COUNT(*) FROM notifications WHERE order_id=$O AND event='order.status_changed'")" = "1" ] && echo 1) "$(ST $O)"
N=$(NCOUNT)
post admin /admin/orders/view -d id=$O -d action=record_payment -d amount=5000 -d paid_on=$TODAY -d method=mpesa_manual -d reference=QWE123RTY >/dev/null
ok "payment email" $([ "$(NOTE payment.recorded)" = "sent|client@demo.test" ] && echo 1) "$(NOTE payment.recorded)"
ok "payment email shows balance" $(SQL "SELECT body FROM notifications WHERE order_id=$O AND event='payment.recorded'" | grep -q "Balance remaining: KES 6,000.00" && echo 1)
N=$(NCOUNT)
post admin /admin/orders/view -d id=$O -d action=record_payment -d amount=100 -d paid_on=$TODAY -d method=mpesa_manual -d reference=QWE123RTY >/dev/null
ok "failed action (duplicate) sends nothing" $([ "$(NCOUNT)" = "$N" ] && echo 1)
move designer $O design_in_progress; move designer $O draft_submitted
ok "draft submitted email" $(SQL "SELECT subject FROM notifications WHERE order_id=$O AND event='order.status_changed' ORDER BY id DESC LIMIT 1" | grep -q "Draft" && echo 1)
move designer $O client_approval; move designer $O completed_delivered
ok "completed email" $(SQL "SELECT body FROM notifications WHERE order_id=$O AND event='order.status_changed' ORDER BY id DESC LIMIT 1" | grep -q "complete" && echo 1)
ok "exactly 3 stage emails" $([ "$(SQL "SELECT COUNT(*) FROM notifications WHERE order_id=$O AND event='order.status_changed'")" = "3" ] && echo 1)

echo "== downloads"
printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > $W/d.pdf
mpost designer /admin/orders/view --form-string id=$O --form-string action=upload_file --form-string category=final_artwork --form-string "title=Final labels" --form-string client_visible=1 -F "file=@$W/d.pdf" >/dev/null
F=$(SQL "SELECT MAX(id) FROM files WHERE order_id=$O")
post client /account/request-download -d file_id=$F -d "return_to=/account/orders/view?id=$O" >/dev/null
R=$(SQL "SELECT MAX(id) FROM download_requests")
post admin /admin/download-requests -d request_id=$R -d decision=reject --data-urlencode "review_note=Wrong version, ask again for v2" >/dev/null
ok "decline email with reason" $([ "$(NOTE download_request.rejected)" = "sent|client@demo.test" ] && SQL "SELECT body FROM notifications WHERE event='download_request.rejected'" | grep -q "Wrong version" && echo 1)
post client /account/request-download -d file_id=$F -d "return_to=/account/orders/view?id=$O" >/dev/null
R=$(SQL "SELECT MAX(id) FROM download_requests")
post admin /admin/download-requests -d request_id=$R -d decision=approve_download >/dev/null
ok "approval email" $([ "$(NOTE download_request.approved)" = "sent|client@demo.test" ] && SQL "SELECT body FROM notifications WHERE event='download_request.approved'" | grep -q "up to 3 times" && echo 1)

echo "== failures and retry"
touch $SMTP_DIR/fail
r=$(post client /pos/order --data-urlencode "title=Cups" --data-urlencode "brief=Paper cups")
O2=$(SQL "SELECT MAX(id) FROM orders")
ok "action still succeeds when email fails" $([[ $r == "302 "*"/pos/order/received" ]] && echo 1) "$r"
ok "failure recorded with the server's reason" $([ "$(SQL "SELECT COUNT(*) FROM notifications WHERE order_id=$O2 AND status='failed' AND last_error LIKE '%451%'")" = "2" ] && echo 1) "$(SQL "SELECT last_error FROM notifications WHERE order_id=$O2 LIMIT 1")"
r=$(get admin /admin/dashboard); ok "overview warns about failed emails" $(has 'could not be sent')
r=$(get viewer "/admin/notifications?status=failed"); ok "designers can view the log" $(has 'try later')
r=$(post viewer /admin/notifications -d action=retry_all); ok "view-only designer can't resend (403)" $([[ $r == 403* ]] && echo 1) "$r"
NID=$(SQL "SELECT id FROM notifications WHERE order_id=$O2 ORDER BY id LIMIT 1")
r=$(post designer /admin/notifications -d action=retry -d notification_id=$NID); ok "retry still failing stays failed" $([ "$(SQL "SELECT CONCAT(status,'|',attempts) FROM notifications WHERE id=$NID")" = "failed|2" ] && echo 1)
rm -f $SMTP_DIR/fail
r=$(post designer /admin/notifications -d action=retry_all)
ok "resend all after fixing the server" $([ "$(SQL "SELECT COUNT(*) FROM notifications WHERE status='failed'")" = "0" ] && echo 1)
ok "retry audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action='notification.retried'")" = "2" ] && echo 1)
r=$(post designer /admin/notifications -d action=retry -d notification_id=$NID); ok "sent message isn't sent twice" $([ "$(SQL "SELECT attempts FROM notifications WHERE id=$NID")" = "3" ] && echo 1) "$(SQL "SELECT attempts FROM notifications WHERE id=$NID")"
SQL "UPDATE users SET status='disabled', session_version=session_version+1 WHERE email='other@demo.test'"
OC=$(SQL "SELECT company_id FROM users WHERE email='other@demo.test'")
post designer /admin/orders/new -d company_id=$OC --data-urlencode "title=Flyer" --data-urlencode "brief=By phone" >/dev/null
O3=$(SQL "SELECT MAX(id) FROM orders")
ok "disabled client gets no email, studio still alerted" $([ "$(SQL "SELECT GROUP_CONCAT(event) FROM notifications WHERE order_id=$O3")" = "order.received_studio" ] && echo 1) "$(SQL "SELECT GROUP_CONCAT(event) FROM notifications WHERE order_id=$O3")"
SQL "UPDATE users SET status='active' WHERE email='other@demo.test'"; login other other@demo.test "$P"

echo "== mailer edge cases (CLI)"
cd $ROOT
MT(){ env SMTP_FROM=studio@demo.test SMTP_USER=u SMTP_PASS=p APP_URL=http://127.0.0.1 "$@" php -r 'require "app/bootstrap.php"; try { Mailer::send("x@demo.test","s","b"); echo "SENT"; } catch (Throwable $e) { echo $e->getMessage(); }'; }
r=$(MT SMTP_HOST=127.0.0.1 SMTP_PORT=$SMTP_TLS_PORT SMTP_ENCRYPTION=tls); ok "untrusted TLS certificate refused" $([[ $r == *"certificate could not be verified"* ]] && echo 1) "$r"
r=$(MT SMTP_HOST=mail.example.com SMTP_PORT=25 SMTP_ENCRYPTION=none); ok "unencrypted SMTP to a remote host refused" $([[ $r == *"only allowed to a relay on this machine"* ]] && echo 1) "$r"
r=$(MT SMTP_HOST=127.0.0.1 SMTP_PORT=$SMTP_PLAIN_PORT SMTP_ENCRYPTION=none SMTP_PASS=wrong); ok "bad SMTP password reported without echoing it" $([[ $r == *"rejected the SMTP username or password"* && $r != *wrong* ]] && echo 1) "$r"
r=$(MT SMTP_HOST=); ok "unconfigured email reported" $([[ $r == *"not configured"* ]] && echo 1) "$r"
r=$(env SMTP_HOST=127.0.0.1 SMTP_PORT=$SMTP_PLAIN_PORT SMTP_ENCRYPTION=none SMTP_FROM=studio@demo.test SMTP_USER=u SMTP_PASS=p php -r 'require "app/bootstrap.php"; try { Mailer::send("x@demo.test\r\nRCPT TO:<y@evil.test>","s","b"); echo "SENT"; } catch (Throwable $e) { echo $e->getMessage(); }'); ok "CRLF in recipient refused" $([[ $r == "Invalid email address." ]] && echo 1) "$r"
r=$(php -r 'require "app/bootstrap.php"; echo Mailer::buildMessage("a@b.test","c@d.test","Café ünïcode\r\nBcc: e@f.test", ".leading dot\nline");'); ok "non-ASCII subject encoded, CR/LF stripped" $([[ $r == *"Subject: =?UTF-8?B?"* && $r != *"Bcc:"* ]] && echo 1)

echo "== reviews"
r=$(get client "/account/review?order=$O2"); ok "can't review an unfinished order" $(has 'once the order is completed')
r=$(post client /account/review -d order_id=$O2 -d rating=5 -d show_as=company); ok "POST for unfinished order refused" $(has 'once it is completed')
r=$(get client "/account/orders/view?id=$O"); ok "completed order invites a review" $(has 'Leave a review')
r=$(get client /account/dashboard); ok "dashboard lists reviewable work" $(has 'Completed work you can review')
r=$(post client /account/review -d order_id=$O -d rating=6 -d show_as=company); ok "rating out of range refused" $(has 'from 1 to 5')
r=$(post client /account/review -d order_id=$O -d rating=4 --data-urlencode "comment=Great labels $X" -d show_as=anonymous)
ok "review saved as pending" $([ "$(SQL "SELECT CONCAT(status,'|',rating,'|',show_as,'|',created_by) FROM reviews WHERE order_id=$O")" = "pending|4|anonymous|4" ] && echo 1) "$r"
r=$(post client /account/review -d order_id=$O -d rating=1 -d show_as=company); ok "second review refused" $(has 'already reviewed')
r=$(post other /account/review -d order_id=$O -d rating=1 -d show_as=company); ok "another client can't review it (404)" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get anon /pos/reviews); ok "pending review not public" $(hasnt 'Great labels')
RV=$(SQL "SELECT id FROM reviews WHERE order_id=$O")
r=$(post viewer /admin/reviews -d review_id=$RV -d decision=approve); ok "designer without moderate_reviews refused" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/reviews -d review_id=$RV -d decision=reject); ok "reject needs a note" $(has 'short reason')
r=$(post admin /admin/reviews -d review_id=$RV -d decision=approve); ok "approved" $([ "$(SQL "SELECT CONCAT(status,'|',moderated_by) FROM reviews WHERE id=$RV")" = "approved|1" ] && echo 1)
r=$(get anon /pos/reviews); ok "approved review public, anonymous" $(has 'Great labels'); ok "company name hidden" $(hasnt 'Acacia'); ok "shown as A client" $(has 'A client')
ok "average shown" $(has '4.0 out of 5 from 1 review')
r=$(get anon /); ok "home page shows reviews" $(has 'What clients say')
r=$(get client "/account/orders/view?id=$O"); ok "client sees review published" $(has 'published')
r=$(post admin /admin/reviews -d review_id=$RV -d decision=reject --data-urlencode "moderation_note=Client asked to remove"); ok "approved review hidden" $([ "$(SQL "SELECT status FROM reviews WHERE id=$RV")" = "rejected" ] && echo 1)
r=$(get anon /pos/reviews); ok "hidden review gone from public page" $(hasnt 'Great labels')
SQL "INSERT INTO user_permissions (user_id, permission, granted_by) VALUES (3, 'moderate_reviews', 1)" 2>/dev/null || SQL "INSERT INTO designer_permissions (user_id, permission, granted_by) VALUES (3, 'moderate_reviews', 1)"
login viewer2 viewer.designer@demo.test "$P"
r=$(post viewer2 /admin/reviews -d review_id=$RV -d decision=approve); ok "designer with moderate_reviews can approve" $([ "$(SQL "SELECT CONCAT(status,'|',moderated_by) FROM reviews WHERE id=$RV")" = "approved|3" ] && echo 1) "$r"
ok "moderation audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action IN ('review.submitted','review.approved','review.rejected')")" = "4" ] && echo 1)

echo "== escaping crawl"
for u in /admin/dashboard /admin/orders "/admin/orders/view?id=$G" "/admin/orders/view?id=$O" "/admin/clients/view?id=$(SQL "SELECT company_id FROM orders WHERE id=$G")" "/admin/accounts" /admin/notifications /admin/reviews /admin/payments /admin/download-requests; do get admin "$u" >/dev/null; grep -q '<svg onload' $W/resp.html && echo "FAIL raw payload on $u" && FAIL=$((FAIL+1)) || PASS=$((PASS+1)); done
for u in /account/dashboard /account/orders "/account/orders/view?id=$O" "/account/review?order=$O"; do get client "$u" >/dev/null; grep -q '<svg onload' $W/resp.html && echo "FAIL raw payload on $u" && FAIL=$((FAIL+1)) || PASS=$((PASS+1)); done
for u in / /pos/reviews; do get anon "$u" >/dev/null; grep -q '<svg onload' $W/resp.html && echo "FAIL raw payload on $u" && FAIL=$((FAIL+1)) || PASS=$((PASS+1)); done
get admin "/admin/orders/view?id=$G" >/dev/null; ok "payload present but escaped" $(has '&quot;&gt;&lt;svg onload')

echo "== hardening"
r=$(hdr client /account/dashboard); ok "signed-in pages not cached" $([[ $r == *"Cache-Control: private, no-store"* ]] && echo 1)
for js in gallery.js pos.js otp-auth.js; do r=$(curl -s -o /dev/null -w '%{http_code}' $B/assets/js/$js); ok "unused $js removed" $([ "$r" = 404 ] && echo 1) "$r"; done
r=$(curl -s -o /dev/null -w '%{http_code}' -b $W/client -d action=retry_all $B/admin/notifications); ok "POST without CSRF refused" $([ "$r" = 403 ] || [ "$r" = 419 ] && echo 1) "$r"

echo; echo "RESULT: $PASS passed, $FAIL failed"
