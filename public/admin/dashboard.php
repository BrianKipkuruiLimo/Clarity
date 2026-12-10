<?php Auth::requireRole(['super_admin','designer']); ?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin Dashboard</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body><main class="container py-5"><h1>Administration</h1><div class="d-flex flex-wrap gap-2">
<a class="btn btn-primary" href="/admin/orders-queue">Orders</a><a class="btn btn-primary" href="/admin/quotation-manager">Quotations</a><a class="btn btn-primary" href="/admin/payments">Payments</a><a class="btn btn-primary" href="/admin/file-requests">File requests</a><a class="btn btn-primary" href="/admin/gallery-publisher">Gallery</a><a class="btn btn-primary" href="/admin/designers">Designers</a><a class="btn btn-primary" href="/admin/otp-manager">OTP access</a>
</div></main></body></html>
