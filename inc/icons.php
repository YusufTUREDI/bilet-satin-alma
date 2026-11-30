<?php
declare(strict_types=1);

/** İnce çizgili satır içi SVG ikonlar. Girdi yalnızca sabit adlardır. */
function icon(string $name): string
{
    $paths = [
        'bus'      => '<rect x="4" y="4" width="16" height="13" rx="2.5"/><path d="M4 11h16M8 17v2M16 17v2M8 14h.01M16 14h.01"/>',
        'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
        'swap'     => '<path d="M7 8h12l-3.5-3.5M17 16H5l3.5 3.5"/>',
        'pin'      => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.3"/>',
        'calendar' => '<rect x="4" y="5.5" width="16" height="14.5" rx="2"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>',
        'shield'   => '<path d="M12 3.5 5 6v5.5c0 4.3 3 7.6 7 9 4-1.4 7-4.7 7-9V6l-7-2.5Z"/><path d="m9 12 2.2 2.2L15.3 10"/>',
        'refund'   => '<path d="M4.5 12a7.5 7.5 0 1 0 2.4-5.5L4.5 8.7"/><path d="M4.5 4.5v4.2h4.2"/>',
        'layers'   => '<path d="m12 4 8 4.2-8 4.2-8-4.2L12 4Z"/><path d="m4 12.5 8 4.2 8-4.2"/>',
        'arrow'    => '<path d="M5 12h14M13.5 6.5 19 12l-5.5 5.5"/>',
        'filter'   => '<path d="M4 6.5h16M7 12h10M10 17.5h4"/>',
        'close'    => '<path d="m6 6 12 12M18 6 6 18"/>',
        'user'     => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c.8-3.6 3.5-5.5 7-5.5s6.2 1.9 7 5.5"/>',
        'ticket'   => '<path d="M4 8.5V6.5h16v2a3.5 3.5 0 0 0 0 7v2H4v-2a3.5 3.5 0 0 0 0-7Z"/><path d="M14 7v10"/>',
        'wheel'    => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2"/><path d="M12 14v6M10.2 11 4.5 9.5M13.8 11l5.7-1.5"/>',
        'wallet'   => '<rect x="4" y="6.5" width="16" height="12" rx="2"/><path d="M15 12.5h5M4 9.5h16"/>',
    ];
    return '<svg class="icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}
