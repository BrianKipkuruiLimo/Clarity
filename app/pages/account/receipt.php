<?php

declare(strict_types=1);

Auth::requireClient();

$payment = ($id = query_id('id')) === null ? null : Payment::find($id);
// Same answer for a missing receipt and another company's receipt.
if ($payment === null || (int) $payment['company_id'] !== (int) Auth::companyId()) {
    abort(404, 'That receipt could not be found.');
}
header('Cache-Control: no-store');
View::start(Payment::receiptNumber($payment), ['area' => 'account']);
View::partial('receipt', ['payment' => $payment, 'backLink' => '/account/payments']);
View::end();
