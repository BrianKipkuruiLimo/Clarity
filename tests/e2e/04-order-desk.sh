#!/bin/bash
# Catalog, direct and quotation orders, visitors, uploads, spam limits.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 04-order-desk
login admin admin@demo.test 'DemoPass-2026!'; login viewer viewer.designer@demo.test 'DemoPass-2026!'; login client client@demo.test 'DemoPass-2026!'
SP(){ SQL "SELECT id FROM catalog_specifications WHERE item_id=$1 AND label='$2'"; }
PAPER=$(SP 4 Paper); SIDES=$(SP 4 'Printed sides'); NAMES=$(SP 4 'Name(s) to print'); BIZ=$(SP 1 'Business name'); ART=$(SP 6 'Artwork supplied'); SIZE=$(SP 6 Size)
ORDERS(){ SQL "SELECT COUNT(*) FROM orders"; }

echo "== Catalog"
r=$(get anon /pos/catalog); ok "catalog renders" $([[ $r == 200* ]] && echo 1) "$r"
ok "fixed price shown with unit" $(has 'KES 2,500.00 per pack of 100')
ok "indicative shown as From" $(has 'From KES 45,000.00')
ok "negotiated shows price on quotation" $(has 'Price on quotation')
SQL "UPDATE catalog_items SET active=FALSE WHERE id=7"
r=$(get anon /pos/catalog); ok "inactive item hidden" $(hasnt 'Custom illustration')
r=$(get anon '/pos/order?item=7'); ok "inactive item order page 404" $([[ $r == 404* ]] && echo 1) "$r"
SQL "UPDATE catalog_items SET active=TRUE WHERE id=7"

echo "== Signed-in client: direct order"
r=$(get client '/pos/order?item=4'); ok "client offered direct order" $(has 'Order now at KES 2,500.00')
N=$(ORDERS)
r=$(post client /pos/order -d item_id=4 -d order_type=direct -d quantity=3 -d "spec[$PAPER]=999gsm" -d "spec[$SIDES]=Double-sided" --data-urlencode "spec[$NAMES]=Amina Wanjiru" --data-urlencode "brief=Cards for the new branch")
ok "invalid choice rejected" $(has 'Choose one of the options')
r=$(post client /pos/order -d item_id=4 -d order_type=direct -d quantity=0 -d "spec[$PAPER]=350gsm matte" -d "spec[$SIDES]=Double-sided" --data-urlencode "brief=x")
ok "quantity below minimum rejected" $(has 'Enter a quantity from 1')
ok "required spec missing rejected" $(has 'This is required')
ok "nothing saved on errors" $([ "$(ORDERS)" = "$N" ] && echo 1)
r=$(post client /pos/order -d item_id=4 -d order_type=direct -d quantity=3 -d "spec[$PAPER]=350gsm matte" -d "spec[$SIDES]=Double-sided" --data-urlencode "spec[$NAMES]=Amina Wanjiru" --data-urlencode "brief=Cards for the new branch")
ok "direct order accepted" $([[ $r == "302 "*"/pos/order/received" ]] && echo 1) "$r"
O=$(SQL "SELECT MAX(id) FROM orders")
ok "order row: direct, client, received" $([ "$(SQL "SELECT CONCAT(order_type,'|',source,'|',status,'|',company_id,'|',client_user_id) FROM orders WHERE id=$O")" = "direct|client_account|order_received|2|4" ] && echo 1)
ok "agreed amount = 3 x 2500 from catalog" $([ "$(SQL "SELECT CONCAT(agreed_amount,'|',agreed_source,'|',agreed_at IS NOT NULL) FROM orders WHERE id=$O")" = "7500.00|catalog_fixed|1" ] && echo 1)
ok "item snapshot with price" $([ "$(SQL "SELECT CONCAT(item_name,'|',pricing_type,'|',quantity,'|',unit_price,'|',line_total) FROM order_items WHERE order_id=$O")" = "Business cards (pack of 100)|fixed|3|2500.00|7500.00" ] && echo 1)
ok "spec answers snapshotted" $([ "$(SQL "SELECT JSON_UNQUOTE(JSON_EXTRACT(specifications,'\$[0].value')) FROM order_items WHERE order_id=$O")" = "350gsm matte" ] && echo 1)
ok "first status history entry by client" $([ "$(SQL "SELECT CONCAT(IFNULL(from_status,'NULL'),'|',to_status,'|',changed_by) FROM order_status_history WHERE order_id=$O")" = "NULL|order_received|4" ] && echo 1)
r=$(get client /pos/order/received); ok "confirmation shows reference" $(has "ORD-$(printf %06d $O)")
r=$(get client /pos/order/received); ok "confirmation only shown once" $([[ $r == "302 "*"/pos/catalog" ]] && echo 1) "$r"
SQL "UPDATE catalog_prices SET amount=3000 WHERE current_item_id=4"
ok "later price change does not alter the order" $([ "$(SQL "SELECT agreed_amount FROM orders WHERE id=$O")" = "7500.00" ] && echo 1)
r=$(post client /pos/order -d item_id=1 -d order_type=direct --data-urlencode "spec[$BIZ]=Acacia" -d quantity=1 --data-urlencode "brief=New logo")
ok "negotiated item cannot be ordered direct" $(has 'needs a quotation')

echo "== Signed-in client: quotation with reference and files"
demo_png $W/ref.png; printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > $W/brief.pdf
printf '<?php system($_GET[1]);' > $W/shell.pdf
r=$(get anon '/pos/order?reference=3'); ok "private project not offered as reference" $(hasnt 'Project you referenced')
r=$(get anon '/pos/order?reference=1'); ok "public project shown as reference" $(has 'Project you referenced')
N=$(ORDERS)
r=$(mpost client /pos/order --form-string item_id=1 --form-string "spec[$BIZ]=Acacia Kids" --form-string quantity=1 --form-string reference_project_id=1 --form-string "brief=A playful sub-brand" -F "files[]=@$W/shell.pdf")
ok "disguised PHP upload refused" $(has 'do not match'); ok "no order created when an upload is refused" $([ "$(ORDERS)" = "$N" ] && echo 1)
ok "no stray file left in storage" $([ -z "$(find $STORAGE/orders -type f 2>/dev/null)" ] && echo 1)
r=$(mpost client /pos/order --form-string item_id=1 --form-string "spec[$BIZ]=Acacia Kids" --form-string quantity=1 --form-string reference_project_id=1 --form-string "brief=A playful sub-brand" -F "files[]=@$W/ref.png" -F "files[]=@$W/brief.pdf")
O2=$(SQL "SELECT MAX(id) FROM orders")
ok "quotation request saved" $([ "$(SQL "SELECT CONCAT(order_type,'|',reference_project_id,'|',IFNULL(agreed_amount,'NULL')) FROM orders WHERE id=$O2")" = "quotation|1|NULL" ] && echo 1) "$r"
ok "two reference files stored, client-visible" $([ "$(SQL "SELECT COUNT(*) FROM files WHERE order_id=$O2 AND category='reference' AND client_visible=1 AND company_id=2")" = 2 ] && echo 1)
ok "quote item has no price" $([ "$(SQL "SELECT IFNULL(unit_price,'NULL') FROM order_items WHERE order_id=$O2")" = "NULL" ] && echo 1)
r=$(post client /pos/order -d reference_project_id=3 --data-urlencode "title=Like the bags" --data-urlencode "brief=Similar please")
ok "referencing a private project by tampering is refused" $(has 'no longer in the gallery')
r=$(post client /pos/order --data-urlencode "title=Shop signage" --data-urlencode "brief=Outdoor sign, 3m wide")
O3=$(SQL "SELECT MAX(id) FROM orders"); ok "free-form quotation (no catalog item)" $([ "$(SQL "SELECT CONCAT(title,'|',order_type,'|',(SELECT COUNT(*) FROM order_items WHERE order_id=$O3)) FROM orders WHERE id=$O3")" = "Shop signage|quotation|0" ] && echo 1)

echo "== Guests (D-044)"
r=$(get anon '/pos/order?item=4'); ok "guest told to sign in for direct order" $(has 'to order it directly')
N=$(ORDERS)
r=$(post anon /pos/order -d item_id=4 -d order_type=direct -d quantity=1 -d "spec[$PAPER]=350gsm matte" -d "spec[$SIDES]=Single-sided" --data-urlencode "spec[$NAMES]=Joe" --data-urlencode "brief=cards" --data-urlencode "contact_name=Joe" --data-urlencode "company_name=Joe Ltd" -d phone=0733000999)
ok "guest direct order refused" $(has 'Please sign in to place a direct order'); ok "nothing saved" $([ "$(ORDERS)" = "$N" ] && echo 1)
r=$(post anon /pos/order --data-urlencode "title=Menu design" --data-urlencode "brief=Restaurant menu" --data-urlencode "contact_name=" -d phone=abc)
ok "guest contact fields validated" $(has 'Enter your name') 
ok "guest phone validated" $(has 'Enter a phone number')
r=$(post anon /pos/order -d item_id=4 -d quantity=2 -d "spec[$PAPER]=350gsm matte" -d "spec[$SIDES]=Single-sided" --data-urlencode "spec[$NAMES]=Joe" --data-urlencode "brief=Cards please" --data-urlencode "contact_name=Joseph Kamau" --data-urlencode "company_name=Kamau Hardware" -d phone=0733000999 -d email=JOE@Example.com)
G=$(SQL "SELECT MAX(id) FROM orders")
ok "guest quote request accepted" $([[ $r == "302 "*"/pos/order/received" ]] && echo 1) "$r"
ok "creates unverified company + pending client" $([ "$(SQL "SELECT CONCAT(c.status,'|',u.status,'|',u.role,'|',u.phone,'|',u.email,'|',o.source,'|',o.order_type) FROM orders o JOIN companies c ON c.id=o.company_id JOIN users u ON u.id=o.client_user_id WHERE o.id=$G")" = "unverified|pending|client|+254733000999|joe@example.com|guest_enquiry|quotation" ] && echo 1)
r=$(get anon /pos/order/received); ok "guest confirmation" $(has "ORD-$(printf %06d $G)")
r=$(post anon /pos/order --data-urlencode "title=Website banner" --data-urlencode "brief=Banner" --data-urlencode "contact_name=Someone" --data-urlencode "company_name=Impostor Co" -d phone=+254711000001)
I=$(SQL "SELECT MAX(id) FROM orders")
ok "guest using an existing client's phone: same confirmation" $([[ $r == "302 "*"/pos/order/received" ]] && echo 1) "$r"
ok "...not attached to the existing account" $([ "$(SQL "SELECT CONCAT(company_id<>2,'|',IFNULL(client_user_id,'NULL')) FROM orders WHERE id=$I")" = "1|NULL" ] && echo 1)
ok "...no duplicate account created" $([ "$(SQL "SELECT COUNT(*) FROM users WHERE phone='+254711000001'")" = 1 ] && echo 1)
r=$(get admin "/admin/orders/view?id=$I"); ok "staff warned about the matching account" $(has 'matches an existing client account')
N=$(ORDERS)
r=$(post anon /pos/order --data-urlencode "title=Spam" --data-urlencode "brief=Spam" --data-urlencode "contact_name=Bot" --data-urlencode "company_name=Bot" -d phone=0700000000 -d website=http://spam.example)
ok "honeypot: bot sees confirmation" $([[ $r == "302 "*"/pos/order/received" ]] && echo 1) "$r"; ok "honeypot: no order saved" $([ "$(ORDERS)" = "$N" ] && echo 1)
SQL "DELETE FROM rate_limits"
for i in 1 2 3 4 5; do post anon /pos/order --data-urlencode "title=T$i" --data-urlencode "brief=B" --data-urlencode "contact_name=R" --data-urlencode "company_name=R$i" -d phone=07220001$i$i >/dev/null; done
r=$(post anon /pos/order --data-urlencode "title=T6" --data-urlencode "brief=B" --data-urlencode "contact_name=R" --data-urlencode "company_name=R6" -d phone=0722000166)
ok "guest rate limit (5 per hour per IP)" $([[ $r == 429* ]] && echo 1) "$r"
SQL "DELETE FROM rate_limits"
r=$(post client /pos/order --data-urlencode "title=After limit" --data-urlencode "brief=Signed-in clients are not limited")
ok "signed-in client not affected by guest limit" $([[ $r == "302 "*"/pos/order/received" ]] && echo 1) "$r"

echo "== Studio inbox"
r=$(get viewer /admin/orders); ok "any designer sees the order inbox" $(has "ORD-$(printf %06d $O)")
ok "new visitor badge" $(has 'New visitor')
r=$(get viewer "/admin/orders?type=direct"); ok "type filter" $([ "$(grep -c 'admin/orders/view' $W/resp.html)" = 1 ] && echo 1)
r=$(get viewer "/admin/orders/view?id=$O"); ok "order view shows specs and agreed price" $([ "$(has 'Double-sided')$(has 'KES 7,500.00')" = 11 ] && echo 1)
r=$(get viewer "/admin/orders/view?id=$O2"); ok "order view shows referenced project and files" $([ "$(has 'Acacia Coffee Roasters brand identity')$(has 'brief.pdf')" = 11 ] && echo 1)
F=$(SQL "SELECT id FROM files WHERE order_id=$O2 AND original_name='brief.pdf'")
h=$(hdr viewer "/admin/files/download?id=$F"); ok "staff file download is an attachment" $(echo "$h" | grep -qi 'content-disposition: attachment; filename="brief.pdf"' && echo 1)
ok "download audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action='file.downloaded' AND entity_id=$F")" = 1 ] && echo 1)
r=$(get client "/admin/files/download?id=$F"); ok "client cannot use staff download" $([[ $r == 403* ]] && echo 1) "$r"
r=$(get anon "/admin/files/download?id=$F"); ok "visitor redirected to sign in" $([[ $r == 302* ]] && echo 1) "$r"
r=$(get client /admin/orders); ok "client blocked from inbox" $([[ $r == 403* ]] && echo 1) "$r"
r=$(get admin /admin/dashboard); ok "overview counts new orders" $(has 'New orders and requests')
r=$(post admin /pos/order --data-urlencode "title=x" --data-urlencode "brief=y"); ok "staff cannot submit via order desk" $([[ $r == 403* ]] && echo 1) "$r"
r=$(curl -s -o /dev/null -w '%{http_code}' -d title=x -d brief=y $B/pos/order); ok "order POST without CSRF refused" $([ "$r" = 403 ] || [ "$r" = 400 ] || [ "$r" = 419 ] && echo 1) "$r"

echo; echo "RESULT: $PASS passed, $FAIL failed"
