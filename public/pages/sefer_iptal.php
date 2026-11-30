<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

$u = require_firm(true);
require_post();
try {
    $tripId = input_int($_POST, 'id');
    $count = cancel_trip(db(), (int)$u['firm_id'], $tripId);
    sec_log('trip_cancelled', ['uid' => $u['id'], 'trip' => $tripId, 'refunds' => $count]);
    flash('success', 'ok.trip_cancelled', ['n' => $count]);
} catch (DomainError $ex) {
    flash('error', $ex->key, $ex->params);
}
redirect(url('firma_sefer_listesi'));
