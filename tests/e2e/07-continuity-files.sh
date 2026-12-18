#!/bin/bash
# Client record, file versions, print specs, download requests.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 07-continuity-files
login admin admin@demo.test 'DemoPass-2026!'; login designer designer@demo.test 'DemoPass-2026!'
login viewer viewer.designer@demo.test 'DemoPass-2026!'; login client client@demo.test 'DemoPass-2026!'
SQL "INSERT INTO companies (name) VALUES ('Other Co'); INSERT INTO users (company_id, name, email, role, status, password_hash) SELECT LAST_INSERT_ID(), 'Other', 'other@demo.test', 'client', 'active', password_hash FROM users WHERE id=4"
login other other@demo.test 'DemoPass-2026!'
OTHERCO=$(SQL "SELECT company_id FROM users WHERE email='other@demo.test'")
FUTURE=$(date -d '+10 days' +%F); TODAY=$(date +%F)
REV(){ SQL "SELECT r.id FROM quotation_revisions r JOIN quotations q ON q.id=r.quotation_id WHERE q.order_id=$1 AND r.revision_no=$2"; }
UP(){ jar=$1; o=$2; shift 2; mpost $jar /admin/orders/view --form-string id=$o --form-string action=upload_file "$@"; }
printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > $W/concepts.pdf; printf '%%PDF-1.4\n2 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > $W/concepts2.pdf
printf '%%PDF-1.4\n3 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > $W/print.pdf; printf '<?php echo 1;' > $W/evil.pdf
demo_png $W/logo.png; cp $W/logo.png $W/brief.png
mpost client /pos/order --form-string item_id=4 --form-string quantity=2 --form-string "spec[$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND label='Paper'")]=350gsm matte" --form-string "spec[$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND label='Printed sides'")]=Double-sided" --form-string "spec[$(SQL "SELECT id FROM catalog_specifications WHERE item_id=4 AND label='Name(s) to print'")]=Amina" --form-string order_type=quotation --form-string "brief=Cards with new logo" -F "files[]=@$W/brief.png" >/dev/null
O=$(SQL "SELECT MAX(id) FROM orders")
post designer /admin/orders/view -d id=$O -d action=create_revision -d submit_mode=send -d amount=6000 -d valid_until=$FUTURE >/dev/null
post client "/account/quotation?order=$O" -d order=$O -d revision_id=$(REV $O 1) -d decision=accepted -d confirm=1 >/dev/null
post admin /admin/orders/view -d id=$O -d action=record_payment -d amount=2000 -d paid_on=$TODAY -d method=cash >/dev/null
post client /pos/order --data-urlencode "title=Other job" --data-urlencode "brief=x" >/dev/null; O2=$(SQL "SELECT MAX(id) FROM orders")
ok "setup done" $([ "$(SQL "SELECT agreed_amount FROM orders WHERE id=$O")" = "6000.00" ] && echo 1)

echo "== Staff uploads and versions"
r=$(UP viewer $O --form-string category=draft --form-string title=X -F "file=@$W/concepts.pdf"); ok "view-only designer cannot upload (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(UP designer $O --form-string category=draft --form-string title= -F "file=@$W/concepts.pdf"); ok "title required for a new file" $(has 'Give the file a title')
r=$(UP designer $O --form-string category=draft --form-string title=Bad -F "file=@$W/evil.pdf"); ok "disguised file refused" $(has 'do not match')
r=$(UP designer $O --form-string category=draft --form-string "title=Card design, round 1" --form-string client_visible=1 -F "file=@$W/concepts.pdf")
D1=$(SQL "SELECT MAX(id) FROM files WHERE order_id=$O AND category='draft'"); ok "draft v1 uploaded, client-visible" $([ "$(SQL "SELECT CONCAT(version_no,'|',IFNULL(version_of_id,'NULL'),'|',client_visible,'|',company_id) FROM files WHERE id=$D1")" = "1|NULL|1|2" ] && echo 1) "$r"
r=$(UP designer $O --form-string category=draft --form-string version_of=$D1 --form-string title= --form-string client_visible=1 --form-string "note=Gold changed to bronze" -F "file=@$W/concepts2.pdf")
D2=$(SQL "SELECT MAX(id) FROM files WHERE order_id=$O AND category='draft'"); ok "draft v2 linked to v1, keeps title" $([ "$(SQL "SELECT CONCAT(version_no,'|',version_of_id,'|',title) FROM files WHERE id=$D2")" = "2|$D1|Card design, round 1" ] && echo 1)
r=$(UP designer $O --form-string category=draft --form-string version_of=$D2 --form-string client_visible=1 -F "file=@$W/concepts.pdf"); D3=$(SQL "SELECT MAX(id) FROM files WHERE order_id=$O AND category='draft'")
ok "versioning from v2 continues the chain (v3)" $([ "$(SQL "SELECT CONCAT(version_no,'|',version_of_id) FROM files WHERE id=$D3")" = "3|$D1" ] && echo 1)
r=$(UP designer $O --form-string category=print_file --form-string version_of=$D1 -F "file=@$W/print.pdf"); ok "new version must be the same kind" $(has 'same kind of file')
r=$(UP designer $O2 --form-string category=draft --form-string version_of=$D1 -F "file=@$W/print.pdf"); ok "cannot version a file from another order" $(has 'Choose a file from this record')
r=$(UP designer $O --form-string category=print_file --form-string "title=Print-ready PDF" -F "file=@$W/print.pdf"); PF=$(SQL "SELECT MAX(id) FROM files WHERE order_id=$O AND category='print_file'")
ok "staff-only print file" $([ "$(SQL "SELECT client_visible FROM files WHERE id=$PF")" = 0 ] && echo 1)
ok "nothing left in storage from refused uploads" $([ "$(SQL "SELECT COUNT(*) FROM files")" = "$(find $STORAGE -type f | wc -l)" ] && echo 1)

echo "== Print specifications"
r=$(post designer /admin/orders/view -d id=$O -d action=record_print_spec); ok "empty spec refused" $(has 'at least one specification')
r=$(post designer /admin/orders/view -d id=$O -d action=record_print_spec -d finished_size="85 x 55 mm" -d material="350gsm matte" -d sides=double -d spec_quantity=200 -d bleed_mm=3)
ok "print spec v1" $([ "$(SQL "SELECT CONCAT(version_no,'|',finished_size,'|',sides,'|',quantity,'|',bleed_mm) FROM order_print_specs WHERE order_id=$O")" = "1|85 x 55 mm|double|200|3.0" ] && echo 1)
r=$(post designer /admin/orders/view -d id=$O -d action=record_print_spec -d finished_size="85 x 55 mm" -d material="400gsm silk" -d sides=double -d spec_quantity=200 -d bleed_mm=x); ok "bad bleed refused" $(has 'Enter millimetres')
r=$(post designer /admin/orders/view -d id=$O -d action=record_print_spec -d finished_size="85 x 55 mm" -d material="400gsm silk" -d sides=double -d spec_quantity=200 -d bleed_mm=3)
ok "changed spec is version 2, v1 kept" $([ "$(SQL "SELECT GROUP_CONCAT(material ORDER BY version_no) FROM order_print_specs WHERE order_id=$O")" = "350gsm matte,400gsm silk" ] && echo 1)
r=$(post viewer /admin/orders/view -d id=$O -d action=record_print_spec -d material=x); ok "view-only designer cannot record specs" $([[ $r == 403* ]] && echo 1) "$r"
post designer /admin/orders/view -d id=$O -d action=add_note -d note_type=agreement --data-urlencode "body=Bronze foil agreed" -d client_visible=1 >/dev/null
post designer /admin/orders/view -d id=$O -d action=add_note -d note_type=general --data-urlencode "body=SECRET internal supplier note" >/dev/null

echo "== Client continuity view"
r=$(get client /account/orders); ok "orders list" $([ "$(has "ORD-$(printf %06d $O)")$(has 'Account sections')" = 11 ] && echo 1)
r=$(get client "/account/orders/view?id=$O"); ok "order page renders" $([[ $r == 200* ]] && echo 1) "$r"
ok "latest draft (v3) with earlier versions" $([ "$(has 'version 3')$(has 'Earlier versions (2)')" = 11 ] && echo 1)
ok "client's own reference file listed" $(has 'brief.png')
ok "staff-only file hidden" $(hasnt 'Print-ready PDF')
ok "print spec: latest and earlier" $([ "$(has '400gsm silk')$(has 'Earlier versions (1)')" = 11 ] && echo 1)
ok "client-visible note shown, staff note hidden" $([ "$(has 'Bronze foil agreed')$(hasnt 'SECRET internal')" = 11 ] && echo 1)
ok "agreed price, paid, balance, receipt" $([ "$(has 'KES 6,000.00')$(has 'KES 4,000.00')$(has 'RCP-')" = 111 ] && echo 1)
ok "specs and brief shown" $([ "$(has 'Double-sided')$(has 'Cards with new logo')" = 11 ] && echo 1)
ok "order again link" $(has 'href="/pos/order?item=4"')
ok "progress history" $(has 'Awaiting client approval')
ok "no direct download links" $(hasnt '/admin/files/download')
r=$(get other "/account/orders/view?id=$O"); ok "other client gets 404" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get client "/admin/files/download?id=$D3"); ok "client cannot use staff download" $([[ $r == 403* ]] && echo 1) "$r"

echo "== Download requests"
r=$(post client /account/request-download -d file_id=$D3 -d "return_to=/account/orders/view?id=$O"); ok "client requests v3" $([ "$(SQL "SELECT CONCAT(status,'|',company_id,'|',requested_by,'|',max_downloads) FROM download_requests WHERE file_id=$D3")" = "pending|2|4|3" ] && echo 1) "$r"
ok "returned to the order page" $([[ $r == *"/account/orders/view?id=$O" ]] && echo 1) "$r"
r=$(post client /account/request-download -d file_id=$D3 -d return_to=/account/orders); r=$(get client /account/orders); ok "duplicate pending request refused" $(has 'already asked')
r=$(post client /account/request-download -d file_id=$PF -d return_to=/account/orders); ok "cannot request a staff-only file" $([ "$(SQL "SELECT COUNT(*) FROM download_requests WHERE file_id=$PF")" = 0 ] && echo 1)
r=$(post other /account/request-download -d file_id=$D3 -d return_to=/account/orders); ok "other company cannot request it" $([ "$(SQL "SELECT COUNT(*) FROM download_requests WHERE file_id=$D3")" = 1 ] && echo 1)
r=$(post client /account/request-download -d file_id=$D3 -d return_to=https://evil.example); ok "no open redirect" $([[ $r == *"/account/orders" ]] && echo 1) "$r"
r=$(get client "/account/orders/view?id=$O"); ok "client sees request pending" $(has 'Download requested')
R=$(SQL "SELECT id FROM download_requests WHERE file_id=$D3")
r=$(get client "/account/download?request=$R"); ok "pending request cannot download" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get viewer /admin/download-requests); ok "staff see waiting requests" $(has 'Card design, round 1')
r=$(post viewer /admin/download-requests -d request_id=$R -d decision=approve_download); ok "view-only designer cannot review (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/download-requests -d request_id=$R -d decision=reject -d review_note=); ok "decline needs a note" $([ "$(SQL "SELECT status FROM download_requests WHERE id=$R")" = pending ] && echo 1)
r=$(post admin /admin/download-requests -d request_id=$R -d decision=approve_download); ok "approved for portal download, 7 days" $([ "$(SQL "SELECT CONCAT(status,'|',delivery_method,'|',reviewed_by,'|',TIMESTAMPDIFF(SECOND, reviewed_at, download_expires_at)) FROM download_requests WHERE id=$R")" = "approved|portal_download|1|604800" ] && echo 1)
r=$(post admin /admin/download-requests -d request_id=$R -d decision=reject -d review_note=x); ok "cannot review twice" $([ "$(SQL "SELECT status FROM download_requests WHERE id=$R")" = approved ] && echo 1)
r=$(get client "/account/orders/view?id=$O"); ok "client sees Download button" $(has "/account/download?request=$R")
r=$(get other "/account/download?request=$R"); ok "other company cannot use the approval" $([[ $r == 404* ]] && echo 1) "$r"
for i in 1 2 3; do h=$(hdr client "/account/download?request=$R"); echo "$h" | grep -qi 'content-disposition: attachment; filename="concepts.pdf"' && C=$((${C:-0}+1)); done
ok "three downloads allowed, as attachments" $([ "${C:-0}" = 3 ] && echo 1)
r=$(get client "/account/download?request=$R"); ok "fourth download refused" $([[ $r == 404* ]] && echo 1) "$r"
ok "count and audit recorded" $([ "$(SQL "SELECT download_count FROM download_requests WHERE id=$R")|$(SQL "SELECT COUNT(*) FROM audit_log WHERE action='file.downloaded' AND entity_id=$D3 AND actor_user_id=4")" = "3|3" ] && echo 1)
r=$(get client "/account/orders/view?id=$O"); ok "after use-up the client can ask again" $(has 'Request again')
post client /account/request-download -d file_id=$D2 -d return_to=/account/orders >/dev/null; R2=$(SQL "SELECT id FROM download_requests WHERE file_id=$D2")
post admin /admin/download-requests -d request_id=$R2 -d decision=reject --data-urlencode "review_note=Use version 3 instead" >/dev/null
r=$(get client "/account/orders/view?id=$O"); ok "client sees decline and reason" $(has 'Use version 3 instead')
post client /account/request-download -d file_id=$D1 -d return_to=/account/orders >/dev/null; R3=$(SQL "SELECT id FROM download_requests WHERE file_id=$D1")
post admin /admin/download-requests -d request_id=$R3 -d decision=sent_off_platform --data-urlencode "review_note=Emailed" >/dev/null
r=$(get client "/account/orders/view?id=$O"); ok "sent off-platform shown" $(has 'Sent to you')
r=$(get client "/account/download?request=$R3"); ok "off-platform approval gives no portal download" $([[ $r == 404* ]] && echo 1) "$r"
post client /account/request-download -d file_id=$D3 -d return_to=/account/orders >/dev/null; R4=$(SQL "SELECT MAX(id) FROM download_requests WHERE file_id=$D3")
post admin /admin/download-requests -d request_id=$R4 -d decision=approve_download >/dev/null
SQL "UPDATE download_requests SET download_expires_at = UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=$R4"
r=$(get client "/account/download?request=$R4"); ok "expired approval refused" $([[ $r == 404* ]] && echo 1) "$r"

echo "== Brand assets and removal"
r=$(mpost viewer /admin/clients/view --form-string company_id=2 --form-string action=upload_asset --form-string title=Logo -F "file=@$W/logo.png"); ok "view-only designer cannot upload assets" $([[ $r == 403* ]] && echo 1) "$r"
r=$(mpost designer /admin/clients/view --form-string company_id=2 --form-string action=upload_asset --form-string "title=Primary logo" --form-string client_visible=1 -F "file=@$W/logo.png")
BA=$(SQL "SELECT MAX(id) FROM files WHERE category='brand_asset'"); ok "brand asset stored at company level" $([ "$(SQL "SELECT CONCAT(company_id,'|',IFNULL(order_id,'NULL'),'|',client_visible) FROM files WHERE id=$BA")" = "2|NULL|1" ] && echo 1) "$r"
r=$(get viewer /admin/clients/view?id=2); ok "client record page: orders, balance, assets" $([ "$(has 'Primary logo')$(has "ORD-$(printf %06d $O)")$(has 'Balance due')" = 111 ] && echo 1)
r=$(get client /account/brand-assets); ok "client sees brand asset" $(has 'Primary logo')
r=$(get other /account/brand-assets); ok "other client does not" $(hasnt 'Primary logo')
r=$(get viewer "/admin/clients/view?id=1"); ok "studio company has no client page" $([[ $r == 404* ]] && echo 1) "$r"
post client /account/request-download -d file_id=$BA -d return_to=/account/brand-assets >/dev/null; R5=$(SQL "SELECT id FROM download_requests WHERE file_id=$BA")
post client /account/request-download -d file_id=$D3 -d return_to=/account/orders >/dev/null; R6=$(SQL "SELECT MAX(id) FROM download_requests WHERE file_id=$D3")
post admin /admin/download-requests -d request_id=$R6 -d decision=approve_download >/dev/null
r=$(post designer /admin/clients/view -d company_id=2 -d action=delete_file -d file_id=$BA -d delete_reason=Wrong); ok "designer cannot remove files (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/clients/view -d company_id=$OTHERCO -d action=delete_file -d file_id=$BA -d delete_reason=Wrong); ok "cannot remove via another client's page" $([ "$(SQL "SELECT deleted_at IS NULL FROM files WHERE id=$BA")" = 1 ] && echo 1)
r=$(post admin /admin/clients/view -d company_id=2 -d action=delete_file -d file_id=$BA -d delete_reason="Superseded"); ok "Super Admin removes asset (soft)" $([ "$(SQL "SELECT CONCAT(deleted_by,'|',delete_reason) FROM files WHERE id=$BA")" = "1|Superseded" ] && echo 1)
ok "pending request for it auto-declined" $([ "$(SQL "SELECT status FROM download_requests WHERE id=$R5")" = rejected ] && echo 1)
ok "stored copy kept" $([ -f "$STORAGE/$(SQL "SELECT storage_path FROM files WHERE id=$BA")" ] && echo 1)
r=$(get client /account/brand-assets); ok "removed asset hidden from client" $(hasnt 'Primary logo')
post admin /admin/orders/view -d id=$O -d action=delete_file -d file_id=$D3 -d delete_reason="Sent in error" >/dev/null
r=$(get client "/account/download?request=$R6"); ok "approved download of a removed file refused" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get client "/account/orders/view?id=$O"); ok "chain now shows v2 as latest" $(has 'version 2')

echo; echo "RESULT: $PASS passed, $FAIL failed"
