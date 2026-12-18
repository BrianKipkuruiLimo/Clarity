#!/bin/bash
# Payments, overpayment, voiding, receipts, lists.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 06-payments
login admin admin@demo.test 'DemoPass-2026!'; login designer designer@demo.test 'DemoPass-2026!'
login viewer viewer.designer@demo.test 'DemoPass-2026!'; login client client@demo.test 'DemoPass-2026!'
SQL "INSERT INTO companies (name) VALUES ('Other Co'); INSERT INTO users (company_id, name, email, role, status, password_hash) SELECT LAST_INSERT_ID(), 'Other', 'other@demo.test', 'client', 'active', password_hash FROM users WHERE id=4"
login other other@demo.test 'DemoPass-2026!'
FUTURE=$(date -d '+10 days' +%F); TODAY=$(date +%F); TOMORROW=$(date -d '+2 days' +%F); LAST=$(date -d '-5 days' +%F)
REV(){ SQL "SELECT r.id FROM quotation_revisions r JOIN quotations q ON q.id=r.quotation_id WHERE q.order_id=$1 AND r.revision_no=$2"; }
PAY(){ post $1 /admin/orders/view -d id=$2 -d action=record_payment "${@:3}"; }
SUMQ(){ SQL "SELECT CONCAT(COALESCE(SUM(CASE WHEN status='confirmed' THEN amount END),0)) FROM payments WHERE order_id=$1"; }
post client /pos/order --data-urlencode "title=Logo refresh" --data-urlencode "brief=Refresh" >/dev/null; O=$(SQL "SELECT MAX(id) FROM orders")
post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=10000 -d valid_until=$FUTURE >/dev/null
post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 1) -d decision=accepted -d confirm=1 >/dev/null
ok "setup: agreed 10,000" $([ "$(SQL "SELECT agreed_amount FROM orders WHERE id=$O")" = "10000.00" ] && echo 1)

echo "== Permissions"
r=$(PAY viewer $O -d amount=100 -d paid_on=$TODAY -d method=cash); ok "view-only designer cannot record (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(PAY designer $O -d amount=100 -d paid_on=$TODAY -d method=cash); ok "designer without manage_payments cannot record (403)" $([[ $r == 403* ]] && echo 1) "$r"
post admin /admin/permissions -d designer_id=2 -d 'permissions[]=manage_orders' -d 'permissions[]=manage_quotations' -d 'permissions[]=upload_files' -d 'permissions[]=manage_payments' >/dev/null
r=$(get designer "/admin/orders/view?id=$O"); ok "after grant, form is shown" $(has 'Record a payment')

echo "== Validation"
r=$(PAY designer $O -d amount=0 -d paid_on=$TOMORROW -d method=mpesa_manual -d reference=); ok "zero amount refused" $(has 'above zero'); ok "future date refused" $(has 'cannot be in the future'); ok "M-Pesa needs a code" $(has 'M-Pesa transaction code')
r=$(PAY designer $O -d amount=100 -d paid_on=$TODAY -d method=mpesa_manual -d reference='ab!'); ok "malformed M-Pesa code refused" $(has '8 to 12 letters')
r=$(PAY designer $O -d amount=-5 -d paid_on=$TODAY -d method=cash); ok "negative amount refused" $(has 'above zero')
ok "nothing recorded" $([ "$(SQL "SELECT COUNT(*) FROM payments")" = 0 ] && echo 1)

echo "== Recording and balances"
demo_png $W/mpesa.png
r=$(mpost designer /admin/orders/view --form-string id=$O --form-string action=record_payment --form-string amount=4000 --form-string paid_on=$LAST --form-string method=mpesa_manual --form-string "reference=slk4 h7xyz2" --form-string "notes=Deposit" -F "proof=@$W/mpesa.png")
P1=$(SQL "SELECT MAX(id) FROM payments")
ok "deposit recorded" $([ "$(SQL "SELECT CONCAT(amount,'|',method,'|',reference,'|',company_id,'|',source,'|',status,'|',recorded_by,'|',paid_on) FROM payments WHERE id=$P1")" = "4000.00|mpesa_manual|SLK4H7XYZ2|2|manual|confirmed|2|$LAST" ] && echo 1) "$r"
ok "proof stored, staff-only" $([ "$(SQL "SELECT CONCAT(f.category,'|',f.client_visible) FROM payments p JOIN files f ON f.id=p.proof_file_id WHERE p.id=$P1")" = "payment_proof|0" ] && echo 1)
r=$(get designer "/admin/orders/view?id=$O"); ok "order page: paid 4,000, balance 6,000" $([ "$(has 'KES 4,000.00')$(has 'KES 6,000.00')" = 11 ] && echo 1)
post client /pos/order --data-urlencode "title=Second job" --data-urlencode "brief=x" >/dev/null; O2=$(SQL "SELECT MAX(id) FROM orders")
r=$(PAY designer $O2 -d amount=500 -d paid_on=$TODAY -d method=mpesa_manual -d reference=SLK4H7XYZ2); ok "same M-Pesa code twice refused, names the receipt" $(has "already recorded on receipt RCP-")
r=$(PAY designer $O2 -d amount=500 -d paid_on=$TODAY -d method=cash); ok "payment before price agreed is allowed" $([ "$(SUMQ $O2)" = "500.00" ] && echo 1)
r=$(get designer "/admin/orders/view?id=$O2"); ok "no balance shown when price not agreed" $(hasnt 'Balance due')
r=$(PAY designer $O -d amount=7000 -d paid_on=$TODAY -d method=cash); ok "overpayment needs confirmation" $(has 'more than the KES 6,000.00 still owed')
ok "...and was not recorded" $([ "$(SUMQ $O)" = "4000.00" ] && echo 1)
r=$(PAY designer $O -d amount=7000 -d paid_on=$TODAY -d method=cash -d confirm_overpayment=1); P2=$(SQL "SELECT MAX(id) FROM payments")
ok "confirmed overpayment recorded" $([ "$(SUMQ $O)" = "11000.00" ] && echo 1)
r=$(get designer "/admin/orders/view?id=$O"); ok "credit of 1,000 shown" $([ "$(has 'Credit (overpaid)')$(has 'KES 1,000.00')" = 11 ] && echo 1)

echo "== Voiding"
r=$(post designer /admin/orders/view -d id=$O -d action=void_payment -d payment_id=$P2 -d void_reason=); ok "void needs a reason" $(has 'Explain why')
r=$(post designer /admin/orders/view -d id=$O2 -d action=void_payment -d payment_id=$P2 --data-urlencode "void_reason=x"); ok "cannot void via another order" $(has 'cannot be voided')
r=$(post viewer /admin/orders/view -d id=$O -d action=void_payment -d payment_id=$P2 --data-urlencode "void_reason=x"); ok "view-only designer cannot void" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post designer /admin/orders/view -d id=$O -d action=void_payment -d payment_id=$P2 --data-urlencode "void_reason=Entered 7000 instead of 6000"); ok "payment voided" $([ "$(SQL "SELECT CONCAT(status,'|',voided_by,'|',void_reason) FROM payments WHERE id=$P2")" = "voided|2|Entered 7000 instead of 6000" ] && echo 1)
ok "voided payment kept, not counted" $([ "$(SQL "SELECT COUNT(*) FROM payments WHERE order_id=$O")|$(SUMQ $O)" = "2|4000.00" ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=void_payment -d payment_id=$P2 --data-urlencode "void_reason=again"); ok "cannot void twice" $(has 'cannot be voided')
post designer /admin/orders/view -d id=$O -d action=void_payment -d payment_id=$P1 --data-urlencode "void_reason=Wrong order" >/dev/null
r=$(PAY designer $O -d amount=4000 -d paid_on=$LAST -d method=mpesa_manual -d reference=SLK4H7XYZ2); ok "a voided code can be recorded again" $([ "$(SUMQ $O)" = "4000.00" ] && echo 1)
ok "payments never deleted (3 rows on order)" $([ "$(SQL "SELECT COUNT(*) FROM payments WHERE order_id=$O")" = 3 ] && echo 1)
ok "record and void audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action IN ('payment.recorded','payment.voided')")" = 6 ] && echo 1)
r=$(SQL "INSERT INTO payments (order_id, company_id, amount, paid_on, method, recorded_by) VALUES ($O, 3, 10, CURDATE(), 'cash', 1)" 2>&1; echo $?); ok "database refuses a payment for the wrong company" $([ "$(SQL "SELECT COUNT(*) FROM payments WHERE company_id=3")" = 0 ] && echo 1)

echo "== Receipts"
P3=$(SQL "SELECT MAX(id) FROM payments"); RN="RCP-$(date -u +%Y)-$(printf %06d $P3)"
r=$(get viewer "/admin/payments/receipt?id=$P3"); ok "staff receipt shows number and amount" $([ "$(has "$RN")$(has 'KES 4,000.00')$(has 'SLK4H7XYZ2')" = 111 ] && echo 1)
r=$(get viewer "/admin/payments/receipt?id=$P2"); ok "voided receipt clearly marked" $(has 'voided on')
r=$(get client "/account/receipt?id=$P3"); ok "client sees own receipt" $(has "$RN")
r=$(get other "/account/receipt?id=$P3"); ok "other client cannot see it (404)" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get client "/admin/payments/receipt?id=$P3"); ok "client cannot use staff receipt page" $([[ $r == 403* ]] && echo 1) "$r"
r=$(get client /account/payments); ok "client payments page: history and balance due" $([ "$(has "$RN")$(has 'Balances due')$(has 'KES 6,000.00')" = 111 ] && echo 1)
r=$(get other /account/payments); ok "other client sees none of it" $(hasnt 'RCP-')

echo "== Studio lists"
r=$(get viewer /admin/payments); ok "payments list with confirmed total (4,500)" $(has 'Confirmed total shown: KES 4,500.00')
r=$(get viewer "/admin/payments?status=voided"); ok "filter by voided" $([ "$(grep -c 'admin/payments/receipt' $W/resp.html)" = 2 ] && echo 1)
r=$(get viewer "/admin/payments?method=cash&from=$TODAY&to=$TODAY"); ok "filter by method and date" $([ "$(grep -c 'admin/payments/receipt' $W/resp.html)" = 2 ] && echo 1)
r=$(get viewer "/admin/payments?tab=outstanding"); ok "balances due tab" $([ "$(has "ORD-$(printf %06d $O)")$(has 'KES 6,000.00')" = 11 ] && echo 1)
r=$(get client /admin/payments); ok "client blocked from studio payments" $([[ $r == 403* ]] && echo 1) "$r"

echo; echo "RESULT: $PASS passed, $FAIL failed"
