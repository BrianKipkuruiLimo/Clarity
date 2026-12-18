<?php

declare(strict_types=1);

// DEMO DATA FOR LOCAL TESTING ONLY. Adds order histories to the demo database so every part of
// V1 has something to look at: a finished job with two quotation revisions, payments, drafts,
// notes, print specs, final artwork and a review; jobs waiting at different stages; visitor
// enquiries to verify or merge; and a pending download request.
//
// Orders are created through the same services the pages use, so the history, audit log and
// rules are exactly what real use produces. Run after database/seed-demo.sql and
// bin/seed-demo-images.php, with the same environment variables as the app:
//   php bin/seed-demo-orders.php

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

if ((int) Database::fetchValue("SELECT COUNT(*) FROM users WHERE email = 'admin@demo.test'") !== 1) {
    fwrite(STDERR, "Load database/seed-demo.sql first. This script only runs on the demo database.\n");
    exit(1);
}
if ((int) Database::fetchValue('SELECT COUNT(*) FROM orders') > 0) {
    fwrite(STDERR, "The database already has orders; nothing added. Reload the demo database to start again.\n");
    exit(1);
}

const ADMIN = 1;
const DESIGNER = 2;
const CLIENT = 4;
$root = rtrim((string) Config::get('files.storage_root'), '/');
$future = (new DateTimeImmutable('+14 days'))->format('Y-m-d');
$today = PaymentService::today();

/** A small but valid PDF with one line of text, so downloads open in a viewer. */
function demo_pdf(string $text): string
{
    $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    $stream = "BT /F1 24 Tf 72 720 Td ($text) Tj ET";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

/**
 * Store demo bytes and add the file record. Pages use FileStorage::store(), which only accepts
 * real HTTP uploads, so this writes the same layout directly.
 */
function demo_file(int $companyId, ?int $orderId, string $category, string $title, string $name, string $bytes, ?int $versionOf = null, bool $visible = true): int
{
    global $root;
    $relative = sprintf('%s/%s/%s.pdf', $orderId === null ? 'brand' : 'orders', gmdate('Y/m'), bin2hex(random_bytes(16)));
    if (!is_dir(dirname($root . '/' . $relative))) {
        mkdir(dirname($root . '/' . $relative), 0750, true);
    }
    file_put_contents($root . '/' . $relative, $bytes);
    chmod($root . '/' . $relative, 0640);
    $first = $versionOf === null ? null : (int) (Database::fetchValue('SELECT COALESCE(version_of_id, id) FROM files WHERE id = :id', ['id' => $versionOf]));
    $versionNo = $first === null ? 1 : 1 + (int) Database::fetchValue('SELECT MAX(version_no) FROM files WHERE id = :id OR version_of_id = :id2', ['id' => $first, 'id2' => $first]);
    return Database::insert(
        'INSERT INTO files (company_id, order_id, category, title, version_of_id, version_no, original_name, storage_path, mime_type, size_bytes, sha256, client_visible, uploaded_by)
         VALUES (:company_id, :order_id, :category, :title, :version_of_id, :version_no, :original_name, :storage_path, :mime, :size, :sha256, :visible, :uploaded_by)',
        ['company_id' => $companyId, 'order_id' => $orderId, 'category' => $category, 'title' => $title, 'version_of_id' => $first,
         'version_no' => $versionNo, 'original_name' => $name, 'storage_path' => $relative, 'mime' => 'application/pdf',
         'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'visible' => $visible ? 1 : 0, 'uploaded_by' => DESIGNER]
    );
}

function stage(int $orderId, string $to): void
{
    $current = (string) Database::fetchValue('SELECT status FROM orders WHERE id = :id', ['id' => $orderId]);
    OrderLifecycle::changeStatus($orderId, $current, $to, null, DESIGNER, false);
}

function revision(int $orderId, int $number): int
{
    return (int) Database::fetchValue(
        'SELECT r.id FROM quotation_revisions r JOIN quotations q ON q.id = r.quotation_id WHERE q.order_id = :id AND r.revision_no = :n',
        ['id' => $orderId, 'n' => $number]
    );
}

try {
    $client = User::find(CLIENT);

    // Brand assets on the client record, with a second version of the logo.
    $logo = demo_file(2, null, 'brand_asset', 'Primary logo (full colour)', 'acacia-logo.pdf', demo_pdf('Acacia Coffee Roasters - logo v1'));
    demo_file(2, null, 'brand_asset', 'Primary logo (full colour)', 'acacia-logo-2024.pdf', demo_pdf('Acacia Coffee Roasters - logo v2'), $logo);
    demo_file(2, null, 'brand_asset', 'Colour and type guide', 'acacia-brand-guide.pdf', demo_pdf('Acacia brand guide'));

    // 1. A finished job: quotation revised, accepted in the portal, deposit, two drafts, a
    //    revision round, print specs, final artwork, balance paid, reviewed.
    $finished = OrderService::submit([
        'title' => 'Coffee bag redesign',
        'brief' => "New 250 g and 1 kg bag designs for our three single-origin coffees.\nKeep the acacia tree mark; warmer colours; space for the roast date sticker.",
    ], null, $client)['order_id'];
    stage($finished, 'brief_under_review');
    OrderLifecycle::addNote($finished, ['note_type' => 'instruction', 'channel' => 'whatsapp', 'client_visible' => '1',
        'body' => 'Amina confirmed sizes: 250 g (120 x 200 mm) and 1 kg (160 x 300 mm). Matte finish.'], DESIGNER);
    QuotationService::createRevision($finished, ['line_description' => ['Bag design, 3 coffees x 2 sizes', 'Print-ready files'],
        'line_quantity' => ['1', '1'], 'line_unit_price' => ['38000', '7000'], 'valid_until' => $future,
        'scope_notes' => 'Two concept directions, two revision rounds.'], true, DESIGNER);
    QuotationService::createRevision($finished, ['line_description' => ['Bag design, 3 coffees x 2 sizes', 'Print-ready files'],
        'line_quantity' => ['1', '1'], 'line_unit_price' => ['34000', '6000'], 'valid_until' => $future,
        'scope_notes' => 'Two concept directions, two revision rounds. Discount agreed for a repeat client.'], true, DESIGNER);
    OrderLifecycle::addNote($finished, ['note_type' => 'agreement', 'channel' => 'phone', 'client_visible' => '1',
        'body' => 'Agreed KES 40,000 (down from 45,000) on a call; 50% deposit before design starts.'], DESIGNER);
    QuotationService::decide($finished, revision($finished, 2), 'accepted', ['method' => 'client_portal'], CLIENT);
    PaymentService::record($finished, ['amount' => '20000', 'paid_on' => $today, 'method' => 'mpesa_manual',
        'reference' => 'SLK4H7XYZ2', 'notes' => '50% deposit'], null, ADMIN);
    stage($finished, 'design_in_progress');
    $draft = demo_file(2, $finished, 'draft', 'Bag concepts', 'bag-concepts-v1.pdf', demo_pdf('Coffee bag concepts - round 1'));
    stage($finished, 'draft_submitted');
    OrderLifecycle::addNote($finished, ['note_type' => 'decision', 'channel' => 'whatsapp', 'client_visible' => '1',
        'body' => 'Client chose concept B; asked for a darker brown and larger origin names.'], DESIGNER);
    stage($finished, 'revision_requested');
    stage($finished, 'design_in_progress');
    demo_file(2, $finished, 'draft', 'Bag concepts', 'bag-concepts-v2.pdf', demo_pdf('Coffee bag concepts - round 2'), $draft);
    stage($finished, 'draft_submitted');
    stage($finished, 'client_approval');
    PrintSpecService::record($finished, ['finished_size' => '120 x 200 mm and 160 x 300 mm', 'material' => 'Kraft paper, matte laminate',
        'colours' => 'CMYK + spot brown', 'sides' => 'double', 'finish' => 'Matte', 'spec_quantity' => '3000', 'bleed_mm' => '3',
        'notes' => 'Leave a 40 x 25 mm clear panel for the roast date sticker.'], DESIGNER);
    $final = demo_file(2, $finished, 'final_artwork', 'Final bag artwork', 'acacia-bags-final.pdf', demo_pdf('Coffee bags - final artwork'));
    demo_file(2, $finished, 'print_file', 'Print-ready files', 'acacia-bags-print.pdf', demo_pdf('Coffee bags - print-ready'));
    stage($finished, 'production_printing');
    stage($finished, 'completed_delivered');
    PaymentService::record($finished, ['amount' => '20000', 'paid_on' => $today, 'method' => 'cash', 'notes' => 'Balance on delivery'], null, ADMIN);
    $review = ReviewService::submit($finished, 2, CLIENT, ['rating' => '5', 'show_as' => 'company',
        'comment' => 'The new bags look fantastic on the shelf. Clear process and quick revisions.']);
    ReviewService::moderate($review, 'approve', null, ADMIN);
    DownloadRequestService::request($final, 2, 'Our printer in Thika needs the final artwork.', CLIENT);

    // 2. A direct order at the catalog price, waiting for the client to review a draft.
    $answers = [];
    foreach (Catalog::specifications(4) as $spec) {
        $answers[$spec['id']] = match ($spec['field_type']) {
            'choice' => $spec['choices'][0],
            'number' => '1',
            'boolean' => '1',
            default => 'Amina Wanjiru, Head Roaster',
        };
    }
    $cards = OrderService::submit(['item_id' => '4', 'order_type' => 'direct', 'quantity' => '2', 'spec' => $answers,
        'brief' => 'Business cards for our new head roaster, same style as the current cards.'], null, $client)['order_id'];
    stage($cards, 'brief_under_review');
    stage($cards, 'awaiting_approval_payment');
    PaymentService::record($cards, ['amount' => '5000', 'paid_on' => $today, 'method' => 'mpesa_manual', 'reference' => 'TBX9QW3ER1'], null, ADMIN);
    stage($cards, 'design_in_progress');
    demo_file(2, $cards, 'draft', 'Card proof', 'business-card-proof.pdf', demo_pdf('Business card proof'));
    stage($cards, 'draft_submitted');

    // 3. A quotation waiting for the client's decision.
    $menu = OrderService::submit(['title' => 'Cafe menu boards', 'reference_project_id' => '1',
        'brief' => 'Three wall-mounted menu boards for the Westlands cafe, in the style of the coffee bags.'], null, $client)['order_id'];
    stage($menu, 'brief_under_review');
    QuotationService::createRevision($menu, ['amount' => '18000', 'valid_until' => $future, 'scope_notes' => 'Design of three A1 boards; printing quoted separately.'], true, DESIGNER);

    // 4. A pending client (no password yet), order entered by the studio after a phone call.
    $baobab = OrderService::submit(['title' => 'Gym opening flyer', 'brief' => 'A5 flyer for the Nyali branch opening, 1,000 copies.'],
        null, null, ['company_id' => 3, 'client_user_id' => 5, 'staff_id' => DESIGNER])['order_id'];
    stage($baobab, 'brief_under_review');

    // 5. Visitor enquiries: one new person (verify), one using Acacia's phone (merge).
    OrderService::submit(['title' => 'Wedding invitations', 'brief' => '120 invitations with RSVP cards, gold foil if possible.',
        'contact_name' => 'Wanjiku Mwangi', 'company_name' => 'Wanjiku Mwangi', 'phone' => '0722333444', 'email' => 'wanjiku@example.test'], null, null);
    OrderService::submit(['title' => 'Gift boxes for Christmas', 'brief' => '200 gift boxes for coffee hampers.',
        'contact_name' => 'Amina', 'company_name' => 'Acacia Coffee', 'phone' => '0711000001'], null, null);

    // Demo actions would otherwise fill the Notifications page with unsent emails.
    Database::execute('DELETE FROM notifications');
} catch (ValidationException $exception) {
    fwrite(STDERR, 'Demo data could not be added: ' . implode(' ', $exception->errors) . "\n");
    exit(1);
}

echo "Demo orders added:\n";
foreach (Database::fetchAll('SELECT o.id, o.title, o.status, c.name FROM orders o JOIN companies c ON c.id = o.company_id ORDER BY o.id') as $row) {
    printf("  %s  %-28s %-26s %s\n", Order::reference((int) $row['id']), $row['title'], Order::statusLabel($row['status']), $row['name']);
}
