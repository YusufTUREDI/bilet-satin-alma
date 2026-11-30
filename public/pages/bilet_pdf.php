<?php
declare(strict_types=1);
require __DIR__ . '/../../inc/bootstrap.php';

is_post();
$u = require_login();
$st = db()->prepare('SELECT k.id, k.seat_no, k.price_cents, k.status, k.purchased_at,
                            t.from_city, t.to_city, t.depart_at, t.arrive_at, f.name AS firm_name
                     FROM tickets k JOIN trips t ON t.id=k.trip_id JOIN firms f ON f.id=t.firm_id
                     WHERE k.id=? AND k.user_id=?');
$st->execute([input_int($_GET, 'id'), $u['id']]);
$k = $st->fetch() ?: render_error(404, 'err.ticket_missing');

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    render_error(503, 'err.pdf');
}
require $autoload;

/** Dompdf flexbox bilmez; bu yüzden tablo tabanlı, yalnızca PDF'e özgü satır içi stilli bir şablon. */
function ticket_pdf_html(array $k, array $u): string
{
    $cell = static fn(string $label, string $value): string =>
        '<td class="cell"><div class="label">' . e($label) . '</div><div class="value">' . e($value) . '</div></td>';
    $route = city_label($k['from_city']) . ' → ' . city_label($k['to_city']);
    return '<!doctype html><html lang="' . e(lang()) . '"><head><meta charset="utf-8"><style>
  @page { margin: 18mm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #161616; }
  table { width: 100%; border-collapse: collapse; }
  .head { background: #05203c; color: #ffffff; }
  .head td { padding: 16px 20px; }
  .brand { font-size: 18px; font-weight: bold; }
  .no { text-align: right; font-size: 14px; }
  .accent { background: #0770e3; height: 5px; }
  .body { border: 1px solid #e0e3eb; border-top: 0; }
  .route { padding: 22px 20px 10px 20px; font-size: 22px; font-weight: bold; color: #05203c; }
  .cell { padding: 10px 20px; width: 50%; vertical-align: top; }
  .label { font-size: 10px; color: #5a6372; text-transform: uppercase; }
  .value { font-size: 14px; font-weight: bold; padding-top: 2px; }
  .price { color: #0770e3; font-size: 18px; }
  .foot { padding: 14px 20px; border-top: 1px dashed #e0e3eb; font-size: 10px; color: #5a6372; }
</style></head><body>
<table><tr class="head"><td class="brand">' . e(t('brand')) . '</td><td class="no">' . e(t('pdf.title')) . ' #' . e($k['id']) . '</td></tr>
<tr><td class="accent" colspan="2"></td></tr></table>
<table class="body">
<tr><td class="route" colspan="2">' . e($route) . '</td></tr>
<tr>' . $cell(t('pdf.firm'), (string)$k['firm_name']) . $cell(t('pdf.seat'), (string)abs((int)$k['seat_no'])) . '</tr>
<tr>' . $cell(t('pdf.depart'), fmt_datetime($k['depart_at'])) . $cell(t('pdf.arrive'), fmt_datetime($k['arrive_at'])) . '</tr>
<tr>' . $cell(t('pdf.status'), status_label('ticket', (string)$k['status'])) . '<td class="cell"><div class="label">' . e(t('pdf.price')) . '</div><div class="value price">' . e(money((int)$k['price_cents'])) . '</div></td></tr>
<tr>' . $cell(t('pdf.passenger'), $u['name'] . ' (' . $u['email'] . ')') . $cell(t('pdf.purchased_at'), fmt_datetime($k['purchased_at'])) . '</tr>
<tr><td class="foot" colspan="2">' . e(t('pdf.note')) . '</td></tr>
</table></body></html>';
}

$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('isPhpEnabled', false);
$options->set('isJavascriptEnabled', false);
$options->set('chroot', BASE_PATH . '/vendor/dompdf');
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml(ticket_pdf_html($k, $u), 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

while (ob_get_level() > 0) {
    ob_end_clean();
}
$dompdf->stream('bilet-' . (int)$k['id'] . '.pdf', ['Attachment' => true]);
exit;
