<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_login();
require_post();
try {
    $ticketId = input_int($_POST, 'ticket_id');
    cancel_ticket(db(), $u['id'], $ticketId);
    sec_log('ticket_refunded', ['uid' => $u['id'], 'ticket' => $ticketId]);
    flash('success', 'ok.cancelled');
} catch (DomainError $ex) {
    flash('error', $ex->key, $ex->params);
}
redirect(url('biletlerim'));
