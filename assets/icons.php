<?php
declare(strict_types=1);

function svg(string $name, int $size = 20, string $class = ''): string {
    $cls = $class ? ' class="' . htmlspecialchars($class) . '"' : '';
    $base = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24"'
          . ' fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"' . $cls . '>';

    $paths = match ($name) {
        'home' =>
            '<path d="M3 12L12 3l9 9"/><path d="M5 10v9a1 1 0 001 1h4v-5h4v5h4a1 1 0 001-1v-9"/>',

        'users' =>
            '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/>'
            . '<circle cx="9" cy="7" r="4"/>'
            . '<path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>',

        'calendar' =>
            '<rect x="3" y="4" width="18" height="18" rx="2"/>'
            . '<line x1="16" y1="2" x2="16" y2="6"/>'
            . '<line x1="8" y1="2" x2="8" y2="6"/>'
            . '<line x1="3" y1="10" x2="21" y2="10"/>',

        'check-circle' =>
            '<path d="M22 11.08V12a10 10 0 11-5.93-9.14"/>'
            . '<polyline points="22 4 12 14.01 9 11.01"/>',

        'x-circle' =>
            '<circle cx="12" cy="12" r="10"/>'
            . '<line x1="15" y1="9" x2="9" y2="15"/>'
            . '<line x1="9" y1="9" x2="15" y2="15"/>',

        'clock' =>
            '<circle cx="12" cy="12" r="10"/>'
            . '<polyline points="12 6 12 12 16 14"/>',

        'briefcase' =>
            '<rect x="2" y="7" width="20" height="14" rx="2"/>'
            . '<path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/>'
            . '<line x1="12" y1="12" x2="12" y2="12"/>',

        'beach' =>
            '<circle cx="12" cy="8" r="3"/>'
            . '<path d="M2 20s3-4 6-4 4 4 7 4 5-4 7-4"/>'
            . '<path d="M2 16s3-3 6-3 4 3 7 3 5-3 7-3"/>',

        'hospital' =>
            '<rect x="3" y="3" width="18" height="18" rx="2"/>'
            . '<path d="M12 8v8M8 12h8"/>',

        'file-text' =>
            '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/>'
            . '<polyline points="14 2 14 8 20 8"/>'
            . '<line x1="16" y1="13" x2="8" y2="13"/>'
            . '<line x1="16" y1="17" x2="8" y2="17"/>'
            . '<polyline points="10 9 9 9 8 9"/>',

        'chevron-right' =>
            '<polyline points="9 18 15 12 9 6"/>',

        'chevron-left' =>
            '<polyline points="15 18 9 12 15 6"/>',

        'bell' =>
            '<path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/>'
            . '<path d="M13.73 21a2 2 0 01-3.46 0"/>',

        'settings' =>
            '<circle cx="12" cy="12" r="3"/>'
            . '<path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06'
            . ' a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4'
            . ' a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15'
            . ' a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82'
            . 'l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0'
            . 'v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06'
            . 'A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/>',

        'trending-up' =>
            '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/>'
            . '<polyline points="17 6 23 6 23 12"/>',

        'monitor' =>
            '<rect x="2" y="3" width="20" height="14" rx="2"/>'
            . '<line x1="8" y1="21" x2="16" y2="21"/>'
            . '<line x1="12" y1="17" x2="12" y2="21"/>',

        'plus' =>
            '<line x1="12" y1="5" x2="12" y2="19"/>'
            . '<line x1="5" y1="12" x2="19" y2="12"/>',

        'search' =>
            '<circle cx="11" cy="11" r="8"/>'
            . '<line x1="21" y1="21" x2="16.65" y2="16.65"/>',

        'download' =>
            '<path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/>'
            . '<polyline points="7 10 12 15 17 10"/>'
            . '<line x1="12" y1="15" x2="12" y2="3"/>',

        'arrow-left' =>
            '<line x1="19" y1="12" x2="5" y2="12"/>'
            . '<polyline points="12 19 5 12 12 5"/>',

        'arrow-right' =>
            '<line x1="5" y1="12" x2="19" y2="12"/>'
            . '<polyline points="12 5 19 12 12 19"/>',

        'x' =>
            '<line x1="18" y1="6" x2="6" y2="18"/>'
            . '<line x1="6" y1="6" x2="18" y2="18"/>',

        'user' =>
            '<path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/>'
            . '<circle cx="12" cy="7" r="4"/>',

        'log-out' =>
            '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/>'
            . '<polyline points="16 17 21 12 16 7"/>'
            . '<line x1="21" y1="12" x2="9" y2="12"/>',

        'bar-chart' =>
            '<line x1="18" y1="20" x2="18" y2="10"/>'
            . '<line x1="12" y1="20" x2="12" y2="4"/>'
            . '<line x1="6" y1="20" x2="6" y2="14"/>',

        'eye' =>
            '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>'
            . '<circle cx="12" cy="12" r="3"/>',

        'archive' =>
            '<polyline points="21 8 21 21 3 21 3 8"/>'
            . '<rect x="1" y="3" width="22" height="5"/>'
            . '<line x1="10" y1="12" x2="14" y2="12"/>',

        'cake' =>
            '<path d="M20 21v-8a2 2 0 00-2-2H6a2 2 0 00-2 2v8"/>'
            . '<path d="M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1"/>'
            . '<path d="M2 21h20"/>'
            . '<path d="M7 8v2M12 8v2M17 8v2M7 4l1 4M12 4l1 4M17 4l1 4"/>',

        'phone' =>
            '<path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6'
            . ' 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81'
            . ' a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45'
            . ' c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/>',

        'mail' =>
            '<path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>'
            . '<polyline points="22,6 12,13 2,6"/>',

        'trash' =>
            '<polyline points="3 6 5 6 21 6"/>'
            . '<path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a1 1 0 011-1h4a1 1 0 011 1v2"/>',

        'edit-2' =>
            '<path d="M17 3a2.828 2.828 0 114 4L7.5 20.5 2 22l1.5-5.5L17 3z"/>',

        'sun' =>
            '<circle cx="12" cy="12" r="5"/>'
            . '<line x1="12" y1="1" x2="12" y2="3"/>'
            . '<line x1="12" y1="21" x2="12" y2="23"/>'
            . '<line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>'
            . '<line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>'
            . '<line x1="1" y1="12" x2="3" y2="12"/>'
            . '<line x1="21" y1="12" x2="23" y2="12"/>'
            . '<line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>'
            . '<line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>',

        'star' =>
            '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',

        'coffee' =>
            '<path d="M18 8h1a4 4 0 010 8h-1"/>'
            . '<path d="M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/>'
            . '<line x1="6" y1="1" x2="6" y2="4"/>'
            . '<line x1="10" y1="1" x2="10" y2="4"/>'
            . '<line x1="14" y1="1" x2="14" y2="4"/>',

        'timer' =>
            '<circle cx="12" cy="12" r="10"/>'
            . '<polyline points="12 6 12 12 16 14"/>',

        'gift' =>
            '<polyline points="20 12 20 22 4 22 4 12"/>'
            . '<rect x="2" y="7" width="20" height="5"/>'
            . '<line x1="12" y1="22" x2="12" y2="7"/>'
            . '<path d="M12 7H7.5a2.5 2.5 0 010-5C11 2 12 7 12 7z"/>'
            . '<path d="M12 7h4.5a2.5 2.5 0 000-5C13 2 12 7 12 7z"/>',

        'id-card' =>
            '<rect x="2" y="5" width="20" height="14" rx="2"/>'
            . '<circle cx="8" cy="12" r="2"/>'
            . '<path d="M14 9h4M14 12h4M14 15h2"/>',

        'hash' =>
            '<line x1="4" y1="9" x2="20" y2="9"/>'
            . '<line x1="4" y1="15" x2="20" y2="15"/>'
            . '<line x1="10" y1="3" x2="8" y2="21"/>'
            . '<line x1="16" y1="3" x2="14" y2="21"/>',

        'external-link' =>
            '<path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/>'
            . '<polyline points="15 3 21 3 21 9"/>'
            . '<line x1="10" y1="14" x2="21" y2="3"/>',

        'alert-triangle' =>
            '<path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>'
            . '<line x1="12" y1="9" x2="12" y2="13"/>'
            . '<line x1="12" y1="17" x2="12.01" y2="17"/>',

        'target' =>
            '<circle cx="12" cy="12" r="10"/>'
            . '<circle cx="12" cy="12" r="6"/>'
            . '<circle cx="12" cy="12" r="2"/>',

        'award' =>
            '<circle cx="12" cy="8" r="6"/>'
            . '<path d="M15.477 12.89L17 22l-5-3-5 3 1.523-9.11"/>',

        'layers' =>
            '<polygon points="12 2 2 7 12 12 22 7 12 2"/>'
            . '<polyline points="2 17 12 22 22 17"/>'
            . '<polyline points="2 12 12 17 22 12"/>',

        'toggle-right' =>
            '<rect x="1" y="5" width="22" height="14" rx="7"/>'
            . '<circle cx="16" cy="12" r="3"/>',

        'sliders' =>
            '<line x1="4" y1="21" x2="4" y2="14"/>'
            . '<line x1="4" y1="10" x2="4" y2="3"/>'
            . '<line x1="12" y1="21" x2="12" y2="12"/>'
            . '<line x1="12" y1="8" x2="12" y2="3"/>'
            . '<line x1="20" y1="21" x2="20" y2="16"/>'
            . '<line x1="20" y1="12" x2="20" y2="3"/>'
            . '<line x1="1" y1="14" x2="7" y2="14"/>'
            . '<line x1="9" y1="8" x2="15" y2="8"/>'
            . '<line x1="17" y1="16" x2="23" y2="16"/>',

        'check-square' =>
            '<polyline points="9 11 12 14 22 4"/>'
            . '<path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/>',

        default => '<circle cx="12" cy="12" r="10"/>',
    };

    return $base . $paths . '</svg>';
}

// SVG avatar with initials + gradient
function svg_avatar(string $name, string $color, int $size = 36): string {
    $initials = avatar_initials($name);
    $id       = 'grad_' . substr(md5($name), 0, 8);
    $dark     = shade_color($color, -30);
    $fs       = (int)($size * 0.38);
    return <<<SVG
    <svg width="{$size}" height="{$size}" viewBox="0 0 {$size} {$size}" xmlns="http://www.w3.org/2000/svg">
      <defs>
        <linearGradient id="{$id}" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%"   stop-color="{$color}"/>
          <stop offset="100%" stop-color="{$dark}"/>
        </linearGradient>
      </defs>
      <circle cx="{$size2}" cy="{$size2}" r="{$size2}" fill="url(#{$id})"/>
      <text x="50%" y="50%" text-anchor="middle" dominant-baseline="central"
            font-family="Inter,system-ui,sans-serif" font-weight="600"
            font-size="{$fs}" fill="#fff" letter-spacing="0.5">{$initials}</text>
    </svg>
    SVG;
    // note: $size2 isn't defined — inline below
}

// Rebuild svg_avatar properly
function render_avatar(string $name, string $color, int $size = 36): string {
    $initials = avatar_initials($name);
    $id       = 'g' . crc32($name);
    $dark     = shade_color($color, -40);
    $half     = $size / 2;
    $fs       = (int)($size * 0.38);
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '" xmlns="http://www.w3.org/2000/svg">'
         . '<defs><linearGradient id="' . $id . '" x1="0%" y1="0%" x2="100%" y2="100%">'
         . '<stop offset="0%" stop-color="' . $color . '"/>'
         . '<stop offset="100%" stop-color="' . $dark . '"/>'
         . '</linearGradient></defs>'
         . '<circle cx="' . $half . '" cy="' . $half . '" r="' . $half . '" fill="url(#' . $id . ')"/>'
         . '<text x="50%" y="50%" text-anchor="middle" dominant-baseline="central"'
         . ' font-family="Inter,system-ui,sans-serif" font-weight="700"'
         . ' font-size="' . $fs . '" fill="#fff">' . htmlspecialchars($initials) . '</text>'
         . '</svg>';
}

function shade_color(string $hex, int $amount): string {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    $r = max(0, min(255, hexdec(substr($hex, 0, 2)) + $amount));
    $g = max(0, min(255, hexdec(substr($hex, 2, 2)) + $amount));
    $b = max(0, min(255, hexdec(substr($hex, 4, 2)) + $amount));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}

// SVG arc progress (0-100)
function svg_arc(float $pct, int $size = 56, string $color = '#6366f1'): string {
    $r   = ($size / 2) - 5;
    $cx  = $size / 2;
    $cy  = $size / 2;
    $circ = 2 * M_PI * $r;
    $dash = round($circ * $pct / 100, 2);
    $gap  = round($circ - $dash, 2);
    $sw   = 4;
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">'
         . '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="#1e293b" stroke-width="' . $sw . '"/>'
         . '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="' . $color . '" stroke-width="' . $sw . '"'
         . ' stroke-dasharray="' . $dash . ' ' . $gap . '" stroke-dashoffset="' . round($circ * 0.25, 2) . '"'
         . ' stroke-linecap="round"/>'
         . '<text x="50%" y="50%" text-anchor="middle" dominant-baseline="central"'
         . ' font-family="\'JetBrains Mono\',monospace" font-size="' . (int)($size * 0.22) . '" font-weight="600"'
         . ' fill="#e2e8f0">' . $pct . '%</text>'
         . '</svg>';
}

// SVG sparkline polyline
function svg_sparkline(array $statuses, int $w = 80, int $h = 28): string {
    $n = count($statuses);
    if ($n < 2) return '';

    $values = array_map(fn($s) => match($s) {
        'present' => 1.0,
        'late'    => 0.7,
        'remote'  => 0.8,
        'sick'    => 0.4,
        'vacation'=> 0.3,
        'absent'  => 0.1,
        default   => 0.0,
    }, $statuses);

    $pad = 3;
    $pw  = $w - $pad * 2;
    $ph  = $h - $pad * 2;

    $points = [];
    foreach ($values as $i => $v) {
        $x = $pad + ($i / ($n - 1)) * $pw;
        $y = $pad + $ph - $v * $ph;
        $points[] = round($x, 1) . ',' . round($y, 1);
    }
    $pts = implode(' ', $points);

    $last  = end($values);
    $color = $last > 0.6 ? '#10b981' : ($last > 0.3 ? '#f59e0b' : '#ef4444');

    return '<svg width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">'
         . '<polyline points="' . $pts . '" fill="none" stroke="' . $color . '" stroke-width="1.5"'
         . ' stroke-linecap="round" stroke-linejoin="round" opacity="0.9"/>'
         . '</svg>';
}

// Animated pulse circle for pending
function svg_pulse(string $color = '#f59e0b', int $size = 10): string {
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">'
         . '<circle cx="' . ($size/2) . '" cy="' . ($size/2) . '" r="' . ($size/2 - 1) . '" fill="' . $color . '" opacity="0.3">'
         . '<animate attributeName="r" from="' . ($size/2 - 2) . '" to="' . ($size/2 - 1) . '" dur="1s" repeatCount="indefinite"/>'
         . '<animate attributeName="opacity" from="0.6" to="0.1" dur="1s" repeatCount="indefinite"/>'
         . '</circle>'
         . '<circle cx="' . ($size/2) . '" cy="' . ($size/2) . '" r="' . ($size/4) . '" fill="' . $color . '"/>'
         . '</svg>';
}
