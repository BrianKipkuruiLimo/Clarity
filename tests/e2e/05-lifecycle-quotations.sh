#!/bin/bash
# Stages, corrections, notes, quotations, acceptance, expiry.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 05-lifecycle-quotations
login admin admin@demo.test 'DemoPass-2026!'; login designer designer@demo.test 'DemoPass-2026!'
login viewer viewer.designer@demo.test 'DemoPass-2026!'; login client client@demo.test 'DemoPass-2026!'
SQL "INSERT INTO companies (name) VALUES ('Other Co'); INSERT INTO users (company_id, name, email, role, status, password_hash) SELECT LAST_INSERT_ID(), 'Other', 'other@demo.test', 'client', 'active', password_hash FROM users WHERE id=4"
login other other@demo.test 'DemoPass-2026!'
BIZ=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=1 AND label='Business name'")
ST(){ SQL "SELECT status FROM orders WHERE id=$1"; }
QS(){ SQL "SELECT CONCAT(status,'|',IFNULL(initial_amount,'NULL'),'|',IFNULL(final_agreed_amount,'NULL')) FROM quotations WHERE order_id=$1"; }
move(){ post $1 /admin/orders/view -d id=$2 -d action=change_status -d from_status=$(ST $2) -d to_status=$3 --data-urlencode "status_note=$4"; }
REV(){ SQL "SELECT r.id FROM quotation_revisions r JOIN quotations q ON q.id=r.quotation_id WHERE q.order_id=$1 AND r.revision_no=$2"; }
TODAY=$(date +%F); FUTURE=$(date -d '+10 days' +%F); PAST=$(date -d '-1 day' +%F)

post client /pos/order -d item_id=1 -d "spec[$BIZ]=Acacia Kids" -d quantity=1 --data-urlencode "brief=Sub-brand logo" >/dev/null
O=$(SQL "SELECT MAX(id) FROM orders")

echo "== Stage changes and permissions"
r=$(get viewer "/admin/orders/view?id=$O"); ok "view-only designer can open the order" $([[ $r == 200* ]] && echo 1) "$r"
r=$(move viewer $O brief_under_review); ok "view-only designer cannot change stage (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post viewer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=100 -d valid_until=$FUTURE); ok "view-only designer cannot create quotation (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(move designer $O brief_under_review "Checking the brief"); ok "designer moves to Brief under review" $([ "$(ST $O)" = brief_under_review ] && echo 1) "$r"
ok "history records from, to, account, note" $([ "$(SQL "SELECT CONCAT(from_status,'|',to_status,'|',changed_by,'|',note) FROM order_status_history WHERE order_id=$O ORDER BY id DESC LIMIT 1")" = "order_received|brief_under_review|2|Checking the brief" ] && echo 1)
r=$(move designer $O design_in_progress); ok "cannot start design without an agreed price" $(has 'price has not been agreed')
r=$(move designer $O completed_delivered); ok "designer cannot jump outside the workflow" $(has 'Ask the Super Administrator')
r=$(post designer /admin/orders/view -d id=$O -d action=change_status -d from_status=order_received -d to_status=brief_under_review); ok "stale stage refused (two people at once)" $(has 'Someone else changed this order')
r=$(move designer $O quotation_sent); ok "cannot set Quotation sent by hand" $(has 'Ask the Super Administrator')

echo "== Quotation revisions"
r=$(post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=100 -d valid_until=$PAST); ok "past validity refused" $(has 'validity date from today')
r=$(post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send --data-urlencode "line_description[]=Logo" -d "line_quantity[]=1" -d "line_unit_price[]=abc" -d valid_until=$FUTURE); ok "bad line price refused" $(has 'Each line needs')
r=$(post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=draft --data-urlencode "line_description[]=Logo concepts" -d "line_quantity[]=1" -d "line_unit_price[]=30,000" --data-urlencode "line_description[]=Extra revision rounds" -d "line_quantity[]=2" -d "line_unit_price[]=5000" -d "line_description[]=" -d "line_quantity[]=" -d "line_unit_price[]=" -d amount=999 -d valid_until=$FUTURE --data-urlencode "scope_notes=Three concepts, two rounds.")
ok "draft saved, total from lines (40,000), not sent" $([ "$(SQL "SELECT CONCAT(r.amount,'|',r.sent_at IS NULL,'|',q.status) FROM quotation_revisions r JOIN quotations q ON q.id=r.quotation_id WHERE q.order_id=$O")" = "40000.00|1|draft" ] && echo 1) "$r"
ok "order still under review; no initial amount yet" $([ "$(ST $O)|$(QS $O)" = "brief_under_review|draft|NULL|NULL" ] && echo 1)
r=$(get client "/account/quotation?order=$O"); ok "client cannot see an unsent draft" $([[ $r == 404* ]] && echo 1) "$r"
r=$(post designer /admin/orders/view -d id=$O -d action=send_draft); ok "draft sent: order at Quotation sent" $([ "$(ST $O)" = quotation_sent ] && echo 1) "$r"
ok "initial amount recorded at first send" $([ "$(QS $O)" = "sent|40000.00|NULL" ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=send_draft); ok "nothing left to send" $(has 'no unsent draft')
r=$(post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=35000 -d valid_until=$FUTURE); ok "revision 2 sent" $([ "$(SQL "SELECT COUNT(*) FROM quotation_revisions r JOIN quotations q ON q.id=r.quotation_id WHERE q.order_id=$O AND sent_at IS NOT NULL")" = 2 ] && echo 1)
ok "initial amount unchanged by revision 2" $([ "$(QS $O)" = "sent|40000.00|NULL" ] && echo 1)
ok "revision 1 kept unchanged" $([ "$(SQL "SELECT amount FROM quotation_revisions WHERE id=$(REV $O 1)")" = "40000.00" ] && echo 1)

echo "== Client decisions in their account"
r=$(get client /account/dashboard); ok "dashboard lists quotation awaiting decision" $(has 'Quotations waiting for your decision')
r=$(get client "/account/quotation?order=$O"); ok "client sees latest revision (35,000)" $(has 'KES 35,000.00')
r=$(get other "/account/quotation?order=$O"); ok "another client cannot open it (404)" $([[ $r == 404* ]] && echo 1) "$r"
r=$(post other "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 2) -d decision=accepted -d confirm=1); ok "another client cannot accept it" $([[ $r == 404* ]] && [ "$(QS $O)" = "sent|40000.00|NULL" ] && echo 1) "$r"
r=$(post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 2) -d decision=accepted); ok "acceptance needs the confirmation box" $(has 'Tick the box')
r=$(post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 1) -d decision=accepted -d confirm=1); ok "cannot accept an outdated revision" $(has 'newer version')
r=$(post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 2) -d decision=rejected --data-urlencode "note=Too high for now"); ok "client declines revision 2" $([ "$(QS $O)" = "rejected|40000.00|NULL" ] && echo 1) "$r"
ok "declining returns the order to Brief under review" $([ "$(ST $O)" = brief_under_review ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=36000 -d valid_until=$FUTURE); ok "revision 3 sent after decline" $([ "$(ST $O)|$(QS $O)" = "quotation_sent|sent|40000.00|NULL" ] && echo 1)
r=$(post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 3) -d decision=accepted -d confirm=1); ok "client accepts revision 3" $([ "$(QS $O)" = "accepted|40000.00|36000.00" ] && echo 1) "$r"
ok "order agreed amount from quotation" $([ "$(SQL "SELECT CONCAT(agreed_amount,'|',agreed_source,'|',agreed_at IS NOT NULL) FROM orders WHERE id=$O")" = "36000.00|quotation|1" ] && echo 1)
ok "order moved to Awaiting approval/payment" $([ "$(ST $O)" = awaiting_approval_payment ] && echo 1)
ok "acceptance evidence: client, revision, IP, browser" $([ "$(SQL "SELECT CONCAT(d.method,'|',d.decided_by,'|',r.revision_no,'|',d.ip_address IS NOT NULL,'|',d.user_agent IS NOT NULL) FROM quotation_decisions d JOIN quotation_revisions r ON r.id=d.revision_id WHERE d.quotation_id=(SELECT id FROM quotations WHERE order_id=$O) AND d.decision='accepted'")" = "client_portal|4|3|1|1" ] && echo 1)
ok "both decisions kept" $([ "$(SQL "SELECT COUNT(*) FROM quotation_decisions WHERE quotation_id=(SELECT id FROM quotations WHERE order_id=$O)")" = 2 ] && echo 1)
r=$(post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 3) -d decision=rejected); ok "cannot decide twice" $(has 'already been accepted')
r=$(post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=1 -d valid_until=$FUTURE); ok "no revisions after acceptance" $(has 'already accepted')
r=$(get admin "/admin/orders/view?id=$O"); ok "studio page shows first and final amounts" $([ "$(has 'KES 40,000.00')$(has 'KES 36,000.00')" = 11 ] && echo 1)

echo "== Full lifecycle"
for s in design_in_progress draft_submitted revision_requested design_in_progress draft_submitted client_approval production_printing completed_delivered; do move designer $O $s >/dev/null; done
ok "walked through all stages to Completed" $([ "$(ST $O)" = completed_delivered ] && echo 1)
ok "every change in history (14 entries)" $([ "$(SQL "SELECT COUNT(*) FROM order_status_history WHERE order_id=$O")" = 14 ] && echo 1)
ok "no history entry without time" $([ "$(SQL "SELECT COUNT(*) FROM order_status_history WHERE order_id=$O AND changed_at IS NULL")" = 0 ] && echo 1)
r=$(move designer $O production_printing); ok "designer cannot reopen a completed order" $(has 'Ask the Super Administrator')
r=$(move admin $O production_printing ""); ok "correction needs a note" $(has 'Explain why')
r=$(move admin $O production_printing "Reprint requested, wrong paper"); ok "Super Admin correction with note" $([ "$(ST $O)" = production_printing ] && echo 1)
ok "correction marked in history" $([ "$(SQL "SELECT note FROM order_status_history WHERE order_id=$O ORDER BY id DESC LIMIT 1")" = "Correction: Reprint requested, wrong paper" ] && echo 1)

echo "== Notes and assignment"
r=$(post designer /admin/orders/view -d id=$O -d action=add_note -d note_type=agreement -d channel=whatsapp --data-urlencode "body=Client agreed gold foil" -d client_visible=1); ok "agreement note added" $([ "$(SQL "SELECT CONCAT(note_type,'|',channel,'|',client_visible,'|',created_by) FROM order_notes WHERE order_id=$O")" = "agreement|whatsapp|1|2" ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=add_note -d note_type=general --data-urlencode "body=Internal: check foil supplier"); ok "staff-only note" $([ "$(SQL "SELECT client_visible FROM order_notes WHERE order_id=$O ORDER BY id DESC LIMIT 1")" = 0 ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=add_note -d note_type=general -d body=); ok "empty note refused" $(has 'Write the note')
r=$(post viewer /admin/orders/view -d id=$O -d action=add_note -d note_type=general -d body=x); ok "view-only designer cannot add notes" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post designer /admin/orders/view -d id=$O -d action=assign -d assigned_designer_id=3); ok "designer assigned" $([ "$(SQL "SELECT assigned_designer_id FROM orders WHERE id=$O")" = 3 ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=assign -d assigned_designer_id=4); ok "a client cannot be assigned" $(has 'Choose an active designer')

echo "== Staff-recorded decision with evidence"
post client /pos/order --data-urlencode "title=Shop signage" --data-urlencode "brief=Outdoor sign" >/dev/null; O2=$(SQL "SELECT MAX(id) FROM orders")
post designer /admin/orders/view -d id=$O2 -d action=create_revision -d submit_mode=send -d amount=15000 -d valid_until=$FUTURE >/dev/null
ok "can send straight from Order received" $([ "$(ST $O2)" = quotation_sent ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O2 -d action=record_decision -d revision_id=$(REV $O2 1) -d decision=accepted -d decision_channel= -d decision_note=); ok "staff decision needs channel and note" $([ "$(has 'Choose how the client told you')$(has 'Note who decided')" = 11 ] && echo 1)
demo_png $W/wa.png
r=$(mpost designer /admin/orders/view --form-string id=$O2 --form-string action=record_decision --form-string revision_id=$(REV $O2 1) --form-string decision=accepted --form-string decision_channel=whatsapp --form-string "decision_note=Amina accepted on WhatsApp" -F "decision_evidence=@$W/wa.png")
ok "staff-recorded acceptance" $([ "$(QS $O2)|$(ST $O2)" = "accepted|15000.00|15000.00|awaiting_approval_payment" ] && echo 1) "$r"
ok "evidence stored, staff-only" $([ "$(SQL "SELECT CONCAT(d.method,'|',d.channel,'|',f.category,'|',f.client_visible) FROM quotation_decisions d JOIN files f ON f.id=d.evidence_file_id WHERE d.quotation_id=(SELECT id FROM quotations WHERE order_id=$O2)")" = "staff_recorded|whatsapp|acceptance_evidence|0" ] && echo 1)

echo "== Expiry and direct orders"
post client /pos/order --data-urlencode "title=Menu" --data-urlencode "brief=Menu boards" >/dev/null; O3=$(SQL "SELECT MAX(id) FROM orders")
post designer /admin/orders/view -d id=$O3 -d action=create_revision -d submit_mode=send -d amount=9000 -d valid_until=$FUTURE >/dev/null
SQL "UPDATE quotations SET valid_until='$PAST' WHERE order_id=$O3; UPDATE quotation_revisions SET valid_until='$PAST' WHERE quotation_id=(SELECT id FROM quotations WHERE order_id=$O3)"
r=$(get client "/account/quotation?order=$O3"); ok "lapsed quotation shown as expired" $(has 'past its validity date')
ok "status expired" $([ "$(SQL "SELECT status FROM quotations WHERE order_id=$O3")" = expired ] && echo 1)
r=$(post client "/account/quotation?order=$O3" -d order=$O3 -d revision_id=$(REV $O3 1) -d decision=accepted -d confirm=1); ok "cannot accept expired quotation" $(has 'has expired')
r=$(post designer /admin/orders/view -d id=$O3 -d action=create_revision -d submit_mode=send -d amount=9500 -d valid_until=$FUTURE); ok "new revision reopens an expired quotation" $([ "$(QS $O3)" = "sent|9000.00|NULL" ] && echo 1)
PAPER=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND label='Paper'"); SIDES=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND label='Printed sides'"); NAMES=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND label='Name(s) to print'")
post client /pos/order -d item_id=4 -d order_type=direct -d quantity=1 -d "spec[$PAPER]=350gsm matte" -d "spec[$SIDES]=Single-sided" -d "spec[$NAMES]=A" -d brief=cards >/dev/null; O4=$(SQL "SELECT MAX(id) FROM orders")
r=$(post designer /admin/orders/view -d id=$O4 -d action=create_revision -d submit_mode=send -d amount=1 -d valid_until=$FUTURE); ok "direct catalog order needs no quotation" $(has 'does not need a quotation')
move designer $O4 brief_under_review >/dev/null; r=$(move designer $O4 awaiting_approval_payment); ok "direct order skips the quotation stage" $([ "$(ST $O4)" = awaiting_approval_payment ] && echo 1) "$r"
r=$(post designer /admin/orders/view -d id=$O4 -d action=bogus); ok "unknown action 400" $([[ $r == 400* ]] && echo 1) "$r"
r=$(curl -s -b $W/designer -o /dev/null -w '%{http_code}' -d id=$O4 -d action=add_note -d note_type=general -d body=x $B/admin/orders/view); ok "POST without CSRF refused" $([ "$r" = 403 ] || [ "$r" = 400 ] && echo 1) "$r"

echo; echo "RESULT: $PASS passed, $FAIL failed"
