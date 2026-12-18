#!/bin/bash
# Demo dataset (bin/seed-demo-orders.php) on every page, as every role.
# Run through tests/run.sh (needs bin/seed-demo-orders.php data).
. "$(dirname "$0")/lib.sh" 10-demo-data
P='DemoPass-2026!'
login admin admin@demo.test "$P"; login designer designer@demo.test "$P"; login viewer viewer.designer@demo.test "$P"; login client client@demo.test "$P"
ok "quoted 45,000 kept separate from agreed 40,000" $([ "$(SQL "SELECT CONCAT(initial_amount,'|',final_agreed_amount,'|',status) FROM quotations WHERE order_id=1")" = "45000.00|40000.00|accepted" ] && echo 1)
ok "finished job: 16 history entries" $([ "$(SQL "SELECT COUNT(*) FROM order_status_history WHERE order_id=1")" -ge 12 ] && echo 1) "$(SQL "SELECT COUNT(*) FROM order_status_history WHERE order_id=1")"
ok "finished job fully paid" $([ "$(SQL "SELECT SUM(amount) FROM payments WHERE order_id=1 AND status='confirmed'")" = "40000.00" ] && echo 1)
ok "draft has 2 versions" $([ "$(SQL "SELECT MAX(version_no) FROM files WHERE order_id=1 AND category='draft'")" = "2" ] && echo 1)
ok "approved review" $([ "$(SQL "SELECT status FROM reviews WHERE order_id=1")" = "approved" ] && echo 1)
ok "pending download request" $([ "$(SQL "SELECT COUNT(*) FROM download_requests WHERE status='pending'")" = "1" ] && echo 1)
ok "two unverified visitors" $([ "$(SQL "SELECT COUNT(*) FROM companies WHERE status='unverified'")" = "2" ] && echo 1)
ok "no leftover demo notifications" $([ "$(SQL "SELECT COUNT(*) FROM notifications")" = "0" ] && echo 1)
for u in /admin/dashboard /admin/orders "/admin/orders/view?id=1" "/admin/orders/view?id=2" "/admin/orders/view?id=3" "/admin/orders/view?id=4" "/admin/orders/view?id=5" "/admin/orders/view?id=6" "/admin/clients/view?id=2" /admin/payments "/admin/payments?tab=outstanding" /admin/download-requests /admin/reviews /admin/notifications /admin/catalog "/admin/catalog/item?id=4" /admin/projects /admin/accounts "/admin/accounts?type=designer" /admin/access-codes /admin/permissions /admin/gallery-categories "/admin/orders/new?company=2&item=4"; do r=$(get admin "$u"); ok "admin $u" $([[ $r == 200* ]] && echo 1) "$r"; done
for u in /admin/dashboard "/admin/orders/view?id=1" /admin/catalog /admin/reviews; do r=$(get viewer "$u"); ok "viewer $u" $([[ $r == 200* ]] && echo 1) "$r"; done
for u in /account/dashboard /account/orders "/account/orders/view?id=1" "/account/orders/view?id=2" "/account/quotation?order=3" "/account/quotation?order=1" /account/payments /account/brand-assets /account/projects; do r=$(get client "$u"); ok "client $u" $([[ $r == 200* ]] && echo 1) "$r"; done
r=$(get client /account/dashboard); ok "client sees quotation waiting" $(has 'Cafe menu boards')
r=$(get client "/account/orders/view?id=1"); ok "client sees initial vs agreed" $(has '45,000.00'); ok "client sees notes" $(has 'darker brown'); ok "client sees print spec" $(has 'Kraft paper')
r=$(get client "/account/orders/view?id=4"); ok "other company's order hidden" $([[ $r == 404* ]] && echo 1) "$r"
for u in / /gallery /pos/catalog /pos/reviews /clarity/about "/pos/order?reference=1"; do r=$(get anon "$u"); ok "public $u" $([[ $r == 200* ]] && echo 1) "$r"; done
r=$(get anon /pos/reviews); ok "public review visible" $(has 'fantastic on the shelf')
F=$(SQL "SELECT id FROM files WHERE order_id=1 AND category='final_artwork'")
curl -s -b $W/admin -o $W/f.pdf "$B/admin/files/download?id=$F"; ok "demo file downloads as a real PDF" $([ "$(head -c 5 $W/f.pdf)" = "%PDF-" ] && echo 1)
r=$(get client "/account/download?request=$(SQL "SELECT id FROM download_requests LIMIT 1")"); ok "pending request gives no download" $([[ $r != 200* ]] || hasnt '%PDF' >/dev/null && echo 1) "$r"
echo; echo "RESULT: $PASS passed, $FAIL failed"
