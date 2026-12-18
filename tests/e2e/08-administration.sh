#!/bin/bash
# Account editing, catalog management, staff orders, verify/merge.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 08-administration
demo_png $W/ref.png
P='DemoPass-2026!'
login admin admin@demo.test "$P"; login designer designer@demo.test "$P"; login viewer viewer.designer@demo.test "$P"; login client client@demo.test "$P"
CNT(){ SQL "$1"; }

echo "== catalog"
r=$(get viewer /admin/catalog); ok "any designer can view catalog" $([[ $r == 200* ]] && echo 1) "$r"
ok "view-only designer sees no add form" $(hasnt 'Add an item')
r=$(post designer /admin/catalog -d action=add_item -d category_id=1 -d name=X -d pricing_type=negotiated -d unit_label=item -d min_quantity=1)
ok "designer without manage_catalog refused" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post designer /admin/catalog/item -d item_id=4 -d action=set_price -d new_price=1)
ok "designer refused price change" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/catalog -d action=save_category --data-urlencode "name=Signage" -d sort_order=90)
ok "category added" $([[ $r == 302* ]] && echo 1) "$r"
CAT=$(SQL "SELECT id FROM catalog_categories WHERE name='Signage'"); ok "category row with slug" $([ "$(SQL "SELECT slug FROM catalog_categories WHERE id=$CAT")" = "signage" ] && echo 1)
r=$(post admin /admin/catalog -d action=add_item -d category_id=$CAT --data-urlencode "name=Shop sign" -d pricing_type=fixed -d unit_label=sign -d min_quantity=1)
ok "fixed item without price refused" $(has 'A fixed-price item needs its price')
r=$(post admin /admin/catalog -d action=add_item -d category_id=$CAT --data-urlencode "name=Shop sign" -d pricing_type=fixed -d price=15000 -d unit_label=sign -d min_quantity=1)
ok "item added, redirect to its page" $([[ $r == "302 "*"/admin/catalog/item?id="* ]] && echo 1) "$r"
IT=$(SQL "SELECT id FROM catalog_items WHERE name='Shop sign'")
ok "initial price recorded" $([ "$(SQL "SELECT amount FROM catalog_prices WHERE current_item_id=$IT")" = "15000.00" ] && echo 1)
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=set_price -d new_price=15000)
ok "unchanged price refused" $(has 'already the current price')
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=set_price -d new_price=18000.50)
ok "price changed" $([[ $r == 302* ]] && echo 1) "$r"
ok "old price closed, history kept" $([ "$(SQL "SELECT CONCAT(COUNT(*),'/',SUM(effective_to IS NULL)) FROM catalog_prices WHERE item_id=$IT")" = "2/1" ] && echo 1)
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=set_price -d new_price=)
ok "fixed item price can't be removed" $(has 'need a price')
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=set_price -d new_price=-5)
ok "negative price refused" $(has 'Enter a price above zero')
r=$(get admin "/admin/catalog/item?id=$IT"); ok "price history shown" $(has 'KES 15,000.00')
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=save_spec --data-urlencode "label=Material" -d field_type=choice --data-urlencode "choices=Acrylic" -d sort_order=1)
ok "choice question with one option refused" $(has 'invalid')
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=save_spec --data-urlencode "label=Material" -d field_type=choice --data-urlencode $'choices=Acrylic\nAluminium\nAcrylic' -d required=1 -d sort_order=1)
ok "choice question added" $([[ $r == 302* ]] && echo 1) "$r"
ok "duplicate choices removed" $([ "$(SQL "SELECT JSON_LENGTH(choices) FROM catalog_specifications WHERE item_id=$IT")" = "2" ] && echo 1)
r=$(get client "/pos/order?item=$IT"); ok "new item orderable with its question" $(has 'Aluminium')
r=$(get client /pos/catalog); ok "new item on public catalog" $(has 'Shop sign')
SPEC=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=$IT")
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=save_spec -d spec_id=$SPEC --data-urlencode "label=Material" -d field_type=choice --data-urlencode $'choices=Acrylic\nAluminium' -d sort_order=1)
ok "question retired (active unticked)" $([ "$(SQL "SELECT active FROM catalog_specifications WHERE id=$SPEC")" = "0" ] && echo 1)
r=$(post admin /admin/catalog/item -d item_id=$IT -d action=save_item -d category_id=$CAT --data-urlencode "name=Shop sign" -d pricing_type=fixed -d unit_label=sign -d min_quantity=1 -d sort_order=0)
ok "item deactivated" $([ "$(SQL "SELECT active FROM catalog_items WHERE id=$IT")" = "0" ] && echo 1)
r=$(get client /pos/catalog); ok "inactive item hidden from clients" $(hasnt 'Shop sign')
r=$(get client "/pos/order?item=$IT"); ok "inactive item order page 404" $([[ $r == 404* ]] && echo 1) "$r"
# price change does not touch past orders
PAPER=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND field_type='choice' ORDER BY sort_order LIMIT 1")
SIDES=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND field_type='choice' ORDER BY sort_order LIMIT 1,1")
NAMES=$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND field_type='text' LIMIT 1")
PO=$(SQL "SELECT JSON_UNQUOTE(JSON_EXTRACT(choices,'\$[0]')) FROM catalog_specifications WHERE id=$PAPER"); SO=$(SQL "SELECT JSON_UNQUOTE(JSON_EXTRACT(choices,'\$[0]')) FROM catalog_specifications WHERE id=$SIDES")
post client /pos/order -d item_id=4 -d order_type=direct -d quantity=1 --data-urlencode "spec[$PAPER]=$PO" --data-urlencode "spec[$SIDES]=$SO" --data-urlencode "spec[$NAMES]=Amina" --data-urlencode "brief=Cards" >/dev/null
O1=$(SQL "SELECT MAX(id) FROM orders")
post admin /admin/catalog/item -d item_id=4 -d action=set_price -d new_price=3000 >/dev/null
ok "past order keeps its price" $([ "$(SQL "SELECT CONCAT(oi.unit_price,'/',o.agreed_amount) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.id=$O1")" = "2500.00/2500.00" ] && echo 1) "$(SQL "SELECT unit_price FROM order_items WHERE order_id=$O1")"
ok "catalog changes audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action LIKE 'catalog.%'")" -ge 7 ] && echo 1)

echo "== edit client / designer"
r=$(get designer "/admin/clients/edit?id=2"); ok "designer can't edit client" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post designer /admin/clients/edit -d company_id=2 --data-urlencode "company_name=Hacked" -d contact_name=x -d email=x@x.test)
ok "designer POST refused" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/clients/edit -d company_id=2 --data-urlencode "company_name=Acacia Coffee Roasters Ltd" --data-urlencode "contact_name=Amina Wanjiru" -d email=designer@demo.test -d phone=+254711000001)
ok "email of another account refused" $(has 'Another account already uses this email')
r=$(post admin /admin/clients/edit -d company_id=2 --data-urlencode "company_name=Acacia Coffee Roasters Ltd" --data-urlencode "contact_name=Amina Wanjiru" -d email=amina@acacia.test -d phone=0711000001)
ok "client details saved" $([[ $r == "302 "*"/admin/clients/view?id=2" ]] && echo 1) "$r"
ok "account sign-in email changed too" $([ "$(SQL "SELECT CONCAT(u.email,'|',c.name) FROM users u JOIN companies c ON c.id=u.company_id WHERE u.id=4")" = "amina@acacia.test|Acacia Coffee Roasters Ltd" ] && echo 1)
login client2 amina@acacia.test "$P"; r=$(get client2 /account/dashboard); ok "client signs in with new email" $([[ $r == 200* ]] && echo 1) "$r"
r=$(get designer "/admin/designers/edit?id=3"); ok "designer can't edit designers" $([[ $r == 403* ]] && echo 1) "$r"
r=$(get admin "/admin/designers/edit?id=4"); ok "designer edit page rejects a client id" $([[ $r == 404* ]] && echo 1) "$r"
r=$(post admin /admin/designers/edit -d user_id=3 --data-urlencode "name=Wanjiru (viewer)" -d email=amina@acacia.test)
ok "designer with client's email refused" $(has 'Another account already uses this email')
r=$(post admin /admin/designers/edit -d user_id=3 --data-urlencode "name=Wanjiru (viewer)" -d email=viewer.designer@demo.test -d phone=0722111222)
ok "designer saved" $([ "$(SQL "SELECT CONCAT(name,'|',phone) FROM users WHERE id=3")" = "Wanjiru (viewer)|+254722111222" ] && echo 1) "$(SQL "SELECT CONCAT(name,'|',phone) FROM users WHERE id=3")"
ok "edits audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action IN ('company.updated','user.updated')")" = "2" ] && echo 1)

echo "== staff-entered orders"
r=$(get viewer /admin/orders/new); ok "designer without manage_orders refused" $([[ $r == 403* ]] && echo 1) "$r"
r=$(get designer "/admin/orders/new?company=2&item=4"); ok "order form for client" $(has 'Direct order at KES 3,000.00')
N=$(SQL "SELECT COUNT(*) FROM orders")
r=$(post designer /admin/orders/new -d company_id=2 -d item_id=4 -d order_type=direct -d quantity=2 --data-urlencode "spec[$PAPER]=$PO" --data-urlencode "spec[$SIDES]=$SO" --data-urlencode "spec[$NAMES]=Amina" --data-urlencode "brief=")
ok "missing brief refused" $(has 'Describe what you need'); ok "nothing saved" $([ "$(SQL "SELECT COUNT(*) FROM orders")" = "$N" ] && echo 1)
r=$(post designer /admin/orders/new -d company_id=2 -d item_id=4 -d order_type=direct -d quantity=2 --data-urlencode "spec[$PAPER]=$PO" --data-urlencode "spec[$SIDES]=$SO" --data-urlencode "spec[$NAMES]=Amina" --data-urlencode "brief=Phoned in: 2 packs")
ok "direct order entered" $([[ $r == "302 "*"/admin/orders/view?id="* ]] && echo 1) "$r"
O2=$(SQL "SELECT MAX(id) FROM orders")
ok "recorded as staff-entered by the designer" $([ "$(SQL "SELECT CONCAT(source,'|',created_by,'|',company_id,'|',agreed_amount,'|',client_user_id) FROM orders WHERE id=$O2")" = "staff|2|2|6000.00|4" ] && echo 1) "$(SQL "SELECT CONCAT(source,'|',created_by,'|',company_id,'|',agreed_amount,'|',IFNULL(client_user_id,'-')) FROM orders WHERE id=$O2")"
ok "history names the designer" $([ "$(SQL "SELECT changed_by FROM order_status_history WHERE order_id=$O2 ORDER BY id LIMIT 1")" = "2" ] && echo 1)
r=$(get client2 /account/orders); ok "client sees the staff-entered order" $(has "ORD-$(printf %06d $O2)")
r=$(mpost designer /admin/orders/new --form-string company_id=3 --form-string "title=Gym flyer" --form-string "brief=Asked on WhatsApp" -F "files[]=@$W/ref.png")
ok "custom request for pending client" $([[ $r == "302 "*"/admin/orders/view?id="* ]] && echo 1) "$r"
O3=$(SQL "SELECT MAX(id) FROM orders")
ok "quotation type with staff-uploaded file" $([ "$(SQL "SELECT CONCAT(o.order_type,'|',(SELECT COUNT(*) FROM files f WHERE f.order_id=o.id AND f.uploaded_by=2)) FROM orders o WHERE o.id=$O3")" = "quotation|1" ] && echo 1) "$(SQL "SELECT order_type FROM orders WHERE id=$O3")"
r=$(post designer /admin/orders/new -d company_id=1 --data-urlencode "title=x" --data-urlencode "brief=y"); ok "studio company refused" $(has 'Choose the client')
r=$(post designer /admin/orders/new -d company_id=2 -d item_id=1 -d order_type=direct --data-urlencode "spec[$(SQL "SELECT id FROM catalog_specifications WHERE item_id=1 LIMIT 1")]=Acacia" -d quantity=1 --data-urlencode "brief=logo")
O4=$(SQL "SELECT MAX(id) FROM orders"); ok "negotiated item becomes a quotation" $([ "$(SQL "SELECT order_type FROM orders WHERE id=$O4")" = "quotation" ] && echo 1) "$r"

echo "== verify / merge visitors"
SQL "DELETE FROM rate_limits"
r=$(mpost anon /pos/order --form-string "title=Menu" --form-string "brief=Cafe menu" --form-string "contact_name=Amina W" --form-string "company_name=Acacia (dup)" --form-string phone=0711000001 -F "files[]=@$W/ref.png")
G1=$(SQL "SELECT MAX(id) FROM orders"); GC1=$(SQL "SELECT company_id FROM orders WHERE id=$G1")
ok "visitor request with client's phone" $([ "$(SQL "SELECT status FROM companies WHERE id=$GC1")" = "unverified" ] && echo 1) "$r"
r=$(get admin "/admin/orders/view?id=$G1"); ok "order page offers the merge" $(has "merge_into=2")
r=$(get designer "/admin/orders/view?id=$G1"); ok "designer not offered merge" $(hasnt "merge_into=")
r=$(get admin "/admin/clients/view?id=$GC1&merge_into=2"); ok "merge form preselects the client" $(has 'value="2" selected')
r=$(post designer /admin/clients/view -d company_id=$GC1 -d action=merge -d target_company_id=2); ok "designer merge refused" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/clients/view -d company_id=$GC1 -d action=merge -d target_company_id=1); ok "merge into studio refused" $([ "$(SQL "SELECT company_id FROM orders WHERE id=$G1")" = "$GC1" ] && echo 1) "$r"
r=$(post admin /admin/clients/view -d company_id=$GC1 -d action=merge -d target_company_id=$GC1); ok "merge into itself refused" $([ "$(SQL "SELECT status FROM companies WHERE id=$GC1")" = "unverified" ] && echo 1)
r=$(post admin /admin/clients/view -d company_id=$GC1 -d action=merge -d target_company_id=2)
ok "merged" $([[ $r == "302 "*"/admin/clients/view?id=2" ]] && echo 1) "$r"
ok "order and its file moved" $([ "$(SQL "SELECT CONCAT(o.company_id,'|',(SELECT GROUP_CONCAT(DISTINCT company_id) FROM files WHERE order_id=o.id)) FROM orders o WHERE o.id=$G1")" = "2|2" ] && echo 1) "$(SQL "SELECT company_id FROM files WHERE order_id=$G1")"
ok "visitor record archived, visitor login disabled" $([ "$(SQL "SELECT CONCAT(c.status,'|',IFNULL((SELECT GROUP_CONCAT(status) FROM users WHERE company_id=c.id),'none')) FROM companies c WHERE c.id=$GC1")" = "archived|none" ] && echo 1) "$(SQL "SELECT CONCAT(c.status,'|',IFNULL((SELECT GROUP_CONCAT(status) FROM users WHERE company_id=c.id),'none')) FROM companies c WHERE c.id=$GC1")"
ok "merge audited" $([ "$(SQL "SELECT COUNT(*) FROM audit_log WHERE action='company.merged' AND entity_id=$GC1")" = "1" ] && echo 1)
r=$(post admin /admin/clients/view -d company_id=$GC1 -d action=merge -d target_company_id=2); ok "second merge refused" $(has 'Only an unverified')
r=$(get client2 /account/orders); ok "client now sees the merged request" $(has "ORD-$(printf %06d $G1)")
r=$(get client2 "/account/orders/view?id=$G1"); ok "client can open it" $([[ $r == 200* ]] && echo 1) "$r"
r=$(get admin "/admin/clients/edit?id=$GC1"); ok "archived record can't be edited" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get admin "/admin/orders/new?company=$GC1"); ok "archived record not offered for new orders" $(hasnt 'Create order')
r=$(post anon /pos/order --data-urlencode "title=Poster" --data-urlencode "brief=Event poster" --data-urlencode "contact_name=Otieno" --data-urlencode "company_name=New Gym" -d phone=0733555666)
GC2=$(SQL "SELECT company_id FROM orders ORDER BY id DESC LIMIT 1")
r=$(post designer /admin/clients/view -d company_id=$GC2 -d action=verify); ok "designer verify refused" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/clients/view -d company_id=$GC2 -d action=verify); ok "visitor verified" $([ "$(SQL "SELECT CONCAT(status,'|',verified_by) FROM companies WHERE id=$GC2")" = "active|1" ] && echo 1) "$r"
r=$(post admin /admin/clients/view -d company_id=$GC2 -d action=verify); ok "verify twice refused" $(has 'Only an unverified')
r=$(post admin /admin/clients/view -d company_id=$GC2 -d action=bogus); ok "unknown action 400" $([[ $r == 400* ]] && echo 1) "$r"
r=$(curl -s -b $W/admin -o /dev/null -w '%{http_code}' -d company_id=2 -d action=verify "$B/admin/clients/view"); ok "POST without CSRF refused" $([ "$r" = "403" ] || [ "$r" = "419" ] && echo 1) "$r"

r=$(post anon /pos/order --data-urlencode "title=Sticker" --data-urlencode "brief=Stickers" --data-urlencode "contact_name=Brian O" --data-urlencode "company_name=Baobab dup" -d phone=0733777888)
GC3=$(SQL "SELECT company_id FROM orders ORDER BY id DESC LIMIT 1"); VU=$(SQL "SELECT id FROM users WHERE company_id=$GC3")
SQL "INSERT INTO otp_codes (user_id, purpose, code_hash, expires_at, issued_by) VALUES ($VU, 'onboarding', REPEAT('a',64), UTC_TIMESTAMP() + INTERVAL 1 DAY, 1)" 
post admin /admin/clients/view -d company_id=$GC3 -d action=merge -d target_company_id=3 >/dev/null
ok "visitor with a login: login disabled on merge" $([ "$(SQL "SELECT status FROM users WHERE id=$VU")" = "disabled" ] && echo 1) "VU=$VU $(SQL "SELECT status FROM users WHERE id=$VU")"
ok "their open access codes revoked" $([ "$(SQL "SELECT COUNT(*) FROM otp_codes WHERE user_id=$VU AND consumed_at IS NULL AND revoked_at IS NULL")" = "0" ] && echo 1)

echo; echo "RESULT: $PASS passed, $FAIL failed"
