#!/bin/bash
# Gallery, case studies, consent, publishing, withdrawal, image access.
# Run through tests/run.sh.
. "$(dirname "$0")/lib.sh" 03-showcase
IMG1=$(SQL "SELECT file_id FROM project_images WHERE project_id=1 ORDER BY sort_order LIMIT 1")
IMG3=$(SQL "SELECT file_id FROM project_images WHERE project_id=3 LIMIT 1")

echo "== Public showcase"
r=$(get anon /); ok "landing page renders" $([[ $r == 200* ]] && echo 1) "$r"
ok "landing shows recent published work" $(has 'Acacia Coffee Roasters brand identity')
ok "landing hides private project" $(hasnt 'Coffee bag packaging')
r=$(get anon /gallery); ok "gallery lists 2 published projects" $([ "$(grep -c 'class="card h-100 project-card"' $W/resp.html)" = 2 ] && echo 1)
ok "company name shown when consent allows" $(has 'For Acacia Coffee Roasters')
ok "company name hidden when consent says no" $(hasnt 'Baobab')
r=$(get anon '/gallery?category=printing'); ok "category filter" $([ "$(grep -c 'project-card"' $W/resp.html)" = 1 ] && echo 1 && true)
ok "filter shows only printing work" $(has 'Gym launch flyers')
r=$(get anon '/gallery?category=nope'); ok "unknown category 404" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get anon '/gallery?page=9'); ok "out-of-range page 404" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get anon '/project?slug=acacia-coffee-roasters-brand-identity'); ok "case study renders" $([[ $r == 200* ]] && echo 1) "$r"
ok "case study shows specs" $(has 'Logo, palette, business cards')
ok "case study has Reference this project link" $(has 'href="/pos/order?reference=1"')
ok "case study paragraphs" $([ "$(grep -c '<p>.*small-batch roasting\|<p>We developed' $W/resp.html)" = 2 ] && echo 1)
r=$(get anon '/project?slug=coffee-bag-packaging'); ok "private project 404 to public" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get anon '/project?slug=../etc'); ok "bad slug 404" $([[ $r == 404* ]] && echo 1) "$r"
h=$(hdr anon "/media/gallery?id=$IMG1"); ok "public image served inline" $(echo "$h" | grep -qi 'content-disposition: inline; filename="image-' && echo 1)
ok "public image cacheable, nosniff" $(echo "$h" | grep -qi 'cache-control: public' && echo "$h" | grep -qi 'nosniff' && echo 1)
ok "original filename not exposed" $(echo "$h" | grep -qi 'placeholder' && echo 0 || echo 1)
r=$(get anon "/media/gallery?id=$IMG3"); ok "private project image 404 to public" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get anon "/media/gallery?id=999999"); ok "unknown image 404" $([[ $r == 404* ]] && echo 1) "$r"

echo "== Roles on images and preview"
login admin admin@demo.test 'DemoPass-2026!'; login designer designer@demo.test 'DemoPass-2026!'
login viewer viewer.designer@demo.test 'DemoPass-2026!'; login client client@demo.test 'DemoPass-2026!'
SQL "INSERT INTO companies (name) VALUES ('Other Co'); INSERT INTO users (company_id, name, email, role, status, password_hash) SELECT LAST_INSERT_ID(), 'Other', 'other@demo.test', 'client', 'active', password_hash FROM users WHERE id=4"
login other other@demo.test 'DemoPass-2026!'
h=$(hdr admin "/media/gallery?id=$IMG3"); ok "staff sees private image, not cached" $(echo "$h" | grep -q '200' && echo "$h" | grep -qi 'cache-control: private, no-store' && echo 1)
r=$(get client "/media/gallery?id=$IMG3"); ok "owning client sees own private image" $([[ $r == 200* ]] && echo 1) "$r"
r=$(get other "/media/gallery?id=$IMG3"); ok "other client cannot see it (404)" $([[ $r == 404* ]] && echo 1) "$r"
r=$(get viewer '/project?slug=coffee-bag-packaging'); ok "staff can preview private project" $(has 'Preview.')
r=$(get client '/project?slug=coffee-bag-packaging'); ok "client cannot preview via public page" $([[ $r == 404* ]] && echo 1) "$r"

echo "== Studio project management"
r=$(get viewer /admin/projects); ok "any designer can list projects" $([[ $r == 200* ]] && echo 1 && true)
ok "list shows consent state" $(has 'No consent yet')
r=$(get viewer /admin/projects/edit); ok "designer without upload_files cannot edit (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(get client /admin/projects); ok "client blocked from studio projects" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post designer /admin/projects/edit --data-urlencode "title=Kilima rebrand" -d company_id=1 -d summary=)
ok "studio company refused as project client" $(has 'Choose the client this work was done for')
r=$(post designer /admin/projects/edit --data-urlencode "title=Acacia menu boards" -d company_id=2 -d gallery_category_id=2 --data-urlencode "summary=Chalk-style menu boards." -d completed_on=2026-12-01 --data-urlencode "spec_label[]=Size" --data-urlencode "spec_value[]=A1" --data-urlencode "spec_label[]=" --data-urlencode "spec_value[]=" --data-urlencode "spec_label[]=Finish" --data-urlencode "spec_value[]=")
ok "half-filled spec row rejected" $(has 'Each specification needs a label')
r=$(post designer /admin/projects/edit --data-urlencode "title=Acacia menu boards" -d company_id=2 -d gallery_category_id=2 --data-urlencode "summary=Chalk-style menu boards." -d completed_on=2026-12-01 --data-urlencode "spec_label[]=Size" --data-urlencode "spec_value[]=A1")
ok "designer with upload_files creates project" $([[ $r == "302 "*"/admin/projects/view?id="* ]] && echo 1) "$r"
P=$(echo "$r" | sed 's/.*id=//')
ok "slug generated" $([ "$(SQL "SELECT slug FROM projects WHERE id=$P")" = "acacia-menu-boards" ] && echo 1)
r=$(post designer /admin/projects/edit --data-urlencode "title=Acacia menu boards" -d company_id=2 --data-urlencode "summary=x")
P2=$(echo "$r" | sed 's/.*id=//'); ok "duplicate title gets unique slug" $([ "$(SQL "SELECT slug FROM projects WHERE id=$P2")" = "acacia-menu-boards-2" ] && echo 1)
demo_png $W/board.png
printf '<?php echo 1;' > $W/evil.png; printf '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' > $W/x.png
r=$(mpost designer /admin/projects/view --form-string id=$P --form-string action=add_images -F "images[]=@$W/evil.png" --form-string "alt_text=Menu board")
ok "PHP disguised as PNG refused" $(has 'do not match')
r=$(mpost designer /admin/projects/view --form-string id=$P --form-string action=add_images -F "images[]=@$W/x.png" --form-string "alt_text=Menu board")
ok "SVG disguised as PNG refused" $(has 'do not match')
r=$(mpost designer /admin/projects/view --form-string id=$P --form-string action=add_images -F "images[]=@$W/board.png" --form-string "alt_text=")
ok "image without description refused" $(has 'Describe the image')
ok "nothing stored after refusals" $([ "$(SQL "SELECT COUNT(*) FROM files WHERE project_id=$P")" = 0 ] && echo 1)
r=$(mpost designer /admin/projects/view --form-string id=$P --form-string action=add_images -F "images[]=@$W/board.png" -F "images[]=@$W/board.png;filename=board2.png" --form-string "alt_text=Menu board")
ok "two images uploaded" $([ "$(SQL "SELECT COUNT(*) FROM project_images WHERE project_id=$P")" = 2 ] && echo 1) "$r"
ok "stored outside web root, not in public/" $([ -z "$(find $ROOT/public -name '*.png' -newer $W/board.png)" ] && echo 1)
IM=$(SQL "SELECT id FROM project_images WHERE project_id=$P ORDER BY sort_order LIMIT 1")
r=$(post designer /admin/projects/view -d id=$P -d action=update_image -d image_id=$IM --data-urlencode "alt_text=Menu board, front" --data-urlencode "caption=Shop counter" -d sort_order=5)
ok "image details updated" $([ "$(SQL "SELECT CONCAT(alt_text,'|',caption,'|',sort_order) FROM project_images WHERE id=$IM")" = "Menu board, front|Shop counter|5" ] && echo 1)
OTHERIMG=$(SQL "SELECT id FROM project_images WHERE project_id=1 LIMIT 1")
r=$(post designer /admin/projects/view -d id=$P -d action=remove_image -d image_id=$OTHERIMG)
ok "cannot remove another project's image via this project" $([ "$(SQL "SELECT COUNT(*) FROM project_images WHERE id=$OTHERIMG")" = 1 ] && echo 1)
r=$(post designer /admin/projects/view -d id=$P -d action=remove_image -d image_id=$IM)
ok "image removed, file soft-deleted and kept on disk" $([ "$(SQL "SELECT COUNT(*) FROM project_images WHERE id=$IM")" = 0 ] && [ "$(SQL "SELECT COUNT(*) FROM files WHERE project_id=$P AND deleted_at IS NOT NULL")" = 1 ] && echo 1)
r=$(post designer /admin/projects/view -d id=$P -d action=publish); ok "designer cannot publish (403)" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post designer /admin/projects/view -d id=$P -d action=record_consent -d channel=phone -d note=x -d confirm=1); ok "designer cannot record consent (403)" $([[ $r == 403* ]] && echo 1) "$r"

echo "== Consent and publication"
r=$(post admin /admin/projects/view -d id=$P -d action=publish); ok "publish blocked without consent" $(has 'has not given consent')
ok "still private" $([ "$(SQL "SELECT gallery_status FROM projects WHERE id=$P")" = private ] && echo 1)
r=$(post admin /admin/projects/view -d id=$P -d action=record_consent -d channel=phone -d note=); ok "staff consent needs a note and confirmation" $(has 'Note who agreed' )
r=$(mpost admin /admin/projects/view --form-string id=$P --form-string action=record_consent --form-string channel=whatsapp --form-string "note=Amina agreed on WhatsApp, 18 Dec" --form-string confirm=1 -F "evidence=@$W/board.png;filename=whatsapp.png")
ok "staff consent recorded with evidence" $([ "$(SQL "SELECT CONCAT(method,'|',channel,'|',show_company_name,'|',evidence_file_id IS NOT NULL) FROM gallery_consents WHERE project_id=$P AND withdrawn_at IS NULL")" = "staff_recorded|whatsapp|0|1" ] && echo 1) "$r"
ok "evidence is not client-visible" $([ "$(SQL "SELECT client_visible FROM files WHERE category='consent_evidence' AND project_id=$P")" = 0 ] && echo 1)
r=$(post admin /admin/projects/view -d id=$P -d action=record_consent -d channel=phone -d note=again -d confirm=1); ok "second active consent refused" $(has 'already recorded')
r=$(post admin /admin/projects/view -d id=$P -d action=publish); ok "publish succeeds with consent, image, summary" $([ "$(SQL "SELECT gallery_status FROM projects WHERE id=$P")" = published ] && echo 1) "$r"
r=$(get anon "/project?slug=acacia-menu-boards"); ok "now public, name hidden per consent" $([[ $r == 200* ]] && [ "$(has 'For Acacia')" = 0 ] && echo 1) "$r"
LASTIMG=$(SQL "SELECT id FROM project_images WHERE project_id=$P")
r=$(post designer /admin/projects/view -d id=$P -d action=remove_image -d image_id=$LASTIMG); ok "cannot remove last image of a published project" $(has 'needs at least one image')
r=$(post designer /admin/projects/edit -d id=$P --data-urlencode "title=Acacia menu boards" -d company_id=2 -d summary=); ok "cannot blank summary while published" $(has 'published project needs a summary')
r=$(post designer /admin/projects/edit -d id=$P --data-urlencode "title=Acacia menu boards" -d company_id=3 --data-urlencode "summary=x"); ok "cannot move consented project to another client" $(has 'cannot be changed')
r=$(post admin /admin/projects/view -d id=$P -d action=withdraw_consent --data-urlencode "note=Client phoned to withdraw")
ok "staff withdrawal unpublishes immediately" $([ "$(SQL "SELECT gallery_status FROM projects WHERE id=$P")" = private ] && echo 1)
r=$(get anon "/project?slug=acacia-menu-boards"); ok "withdrawn project 404 publicly" $([[ $r == 404* ]] && echo 1) "$r"
ok "withdrawal kept in history" $([ "$(SQL "SELECT COUNT(*) FROM gallery_consents WHERE project_id=$P AND withdrawn_at IS NOT NULL AND withdrawal_note='Client phoned to withdraw'")" = 1 ] && echo 1)
r=$(get admin "/admin/projects/view?id=$P"); ok "history shown to admin" $(has 'Earlier consents (1)')
ok "publication history shown" $(has 'consent withdrawn')

echo "== Client consent in their account"
r=$(get client /account/projects); ok "client sees their projects" $(has 'Coffee bag packaging')
ok "client does not see other companies' projects" $(hasnt 'Gym launch flyers')
r=$(get client '/account/consent?project=2'); ok "client cannot open another company's project (404)" $([[ $r == 404* ]] && echo 1) "$r"
r=$(post client '/account/consent?project=2' -d project=2 -d agree=1); ok "client cannot consent for another company" $([[ $r == 404* ]] && echo 1) "$r"
r=$(post client '/account/consent?project=3' -d project=3 -d show_company_name=1); ok "consent needs the agree box" $(has 'Tick the box')
r=$(post client '/account/consent?project=3' -d project=3 -d show_company_name=1 -d agree=1)
ok "client gives consent with name" $([ "$(SQL "SELECT CONCAT(method,'|',show_company_name,'|',granted_by,'|',wording_version) FROM gallery_consents WHERE project_id=3 AND withdrawn_at IS NULL")" = "client_portal|1|4|v1-draft" ] && echo 1)
ok "exact wording stored" $([ "$(SQL "SELECT wording_text LIKE '%with our company name%' FROM gallery_consents WHERE project_id=3 AND withdrawn_at IS NULL")" = 1 ] && echo 1)
ok "consent does not publish by itself" $([ "$(SQL "SELECT gallery_status FROM projects WHERE id=3")" = private ] && echo 1)
r=$(post admin /admin/projects/view -d id=3 -d action=publish); r=$(get anon /project?slug=coffee-bag-packaging); ok "admin publishes; name shown" $(has 'For Acacia Coffee Roasters')
r=$(post client '/account/consent?project=3' -d project=3 -d action=withdraw); ok "client withdraws" $([ "$(SQL "SELECT gallery_status FROM projects WHERE id=3")" = private ] && echo 1)
r=$(get anon "/media/gallery?id=$IMG3"); ok "image 404 to public after withdrawal" $([[ $r == 404* ]] && echo 1) "$r"
ok "withdrawal audited with client as actor" $([ "$(SQL "SELECT actor_user_id FROM audit_log WHERE action='project.unpublished' AND entity_id=3 ORDER BY id DESC LIMIT 1")" = 4 ] && echo 1)
SQL "UPDATE projects SET gallery_status='published' WHERE id=3"
r=$(get anon /project?slug=coffee-bag-packaging); ok "published flag without consent still hidden (defence in depth)" $([[ $r == 404* ]] && echo 1) "$r"
SQL "UPDATE projects SET gallery_status='private' WHERE id=3"

echo "== Categories and CSRF"
r=$(post designer /admin/gallery-categories -d name=Signage -d sort_order=50); ok "designer cannot manage categories" $([[ $r == 403* ]] && echo 1) "$r"
r=$(post admin /admin/gallery-categories -d name=Signage -d sort_order=50); ok "admin adds category" $([ "$(SQL "SELECT slug FROM gallery_categories WHERE name='Signage'")" = signage ] && echo 1)
r=$(post admin /admin/gallery-categories -d name=Branding -d sort_order=1); ok "duplicate category refused" $([ "$(SQL "SELECT COUNT(*) FROM gallery_categories WHERE slug='branding'")" = 1 ] && echo 1)
r=$(get anon /gallery); ok "empty category hidden from public filter" $(hasnt 'Signage')
r=$(curl -s -b $W/admin -o /dev/null -w '%{http_code}' -d id=2 -d action=unpublish $B/admin/projects/view); ok "POST without CSRF token refused" $([ "$r" = 403 ] || [ "$r" = 419 ] || [ "$r" = 400 ] && echo 1) "$r"
ok "project 2 still published" $([ "$(SQL "SELECT gallery_status FROM projects WHERE id=2")" = published ] && echo 1)
r=$(post admin /admin/projects/view -d id=2 -d action=bogus); ok "unknown action 400" $([[ $r == 400* ]] && echo 1) "$r"

echo; echo "RESULT: $PASS passed, $FAIL failed"
