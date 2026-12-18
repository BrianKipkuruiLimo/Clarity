<?php

declare(strict_types=1);

// All staff can view receipts, as they can view every order (D-036).
Auth::requireStaff();

$payment = ($id = query_id('id')) === null ? null : Payment::find($id);
if ($payment === null) {
    abort(404, 'That receipt could not be found.');
}
View::start(Payment::receiptNumber($payment), ['area' => 'admin']);
View::partial('receipt', ['payment' => $payment, 'backLink' => '/admin/orders/view?id=' . (int) $payment['order_id']]);
View::end();
