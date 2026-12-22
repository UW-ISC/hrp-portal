<?php
 defined('ABSPATH') or die('Access denied.');
// Original code-drawn pictograms; provider names identify the existing integration.
$wdtArtScenes = [
    'simple' => ['HTML', 'M6 8h36v32H6z M6 18h36 M18 18v22 M30 18v22 M6 29h36'],
    'source' => ['API', 'M12 30a9 9 0 0 1-1-18 13 13 0 0 1 25 3 8 8 0 0 1 0 16 M18 25l-5 5 5 5 M30 25l5 5-5 5 M27 23l-6 14'],
    'manual' => [__('Edit', 'wpdatatables'), 'M7 9h25v30H7z M12 16h12 M12 23h8 M25 33l3-9L40 12l6 6-12 12z'],
    'file' => ['CSV', 'M7 5h20l8 8v12 M27 5v9h8 M7 5v35h16 M13 20h13 M13 27h9 M35 25v19 M28 37l7 7 7-7'],
    'wp' => ['WordPress', 'M5 13c0-10 38-10 38 0s-38 10-38 0 M5 13v23c0 10 38 10 38 0V13 M5 25c0 10 38 10 38 0'],
    'mysql' => ['MySQL', 'M5 12c0-10 38-10 38 0s-38 10-38 0 M5 12v24c0 10 38 10 38 0V12 M5 24c0 10 38 10 38 0 M16 22l-5 4 5 4 M32 22l5 4-5 4'],
    'posts' => ['WP_Query', 'M7 5h34v38H7z M13 12h10v9H13z M28 12h7 M28 18h7 M13 28h22 M13 35h16'],
    'woo' => ['Woo', 'M3 7h7l6 24h22l7-17H12 M19 39a3 3 0 1 0 0 .1 M35 39a3 3 0 1 0 0 .1'],
    'ivy' => ['IvyForms', 'M8 5h32v38H8z M14 13h5 M24 13h10 M14 23h5 M24 23h10 M15 34l5 4 12-10'],
];
$wdtArtScene = $wdtArtScenes[$wdtWizardArtType ?? ''] ?? null;
?>
<span class="wdt-wizard-art<?php echo !empty($wdtWizardChart) ? ' wdt-wizard-art--chart' : ''; ?><?php echo $wdtArtScene ? ' wdt-wizard-art--'.esc_attr($wdtWizardArtType) : ''; ?>" aria-hidden="true">
    <?php if ($wdtArtScene) : ?>
    <span class="wdt-wizard-source"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="<?php echo esc_attr($wdtArtScene[1]); ?>"/></svg><b><?php echo esc_html($wdtArtScene[0]); ?></b></span>
    <?php else : ?>
    <span class="wdt-wizard-data"><i></i><i></i><i></i><i></i><i></i><i></i></span>
    <?php endif; ?>
    <?php if ($wdtArtScene) : ?>
    <span class="wdt-tabella-character wdt-scene-character"><svg viewBox="0 0 20 20" shape-rendering="crispEdges">
        <path fill="#8059ef" d="M6 3h8v2h2v10h-2v2H6v-2H4V5h2z M5 16h3v3H5z M12 16h3v3h-3z"/>
        <path fill="#ec7ccc" d="M6 3h6v2H6z M4 5h6v4H4z"/><path fill="#52d9e2" d="M12 5h4v8h-4z"/>
        <path fill="#bba5ff" d="M6 9h6v6H6z"/>
        <g class="wdt-scene-eyes"><path fill="white" d="M7 7h2v4H7z M12 7h2v4h-2z"/><path fill="#152133" d="M8 8h1v2H8z M12 8h1v2h-1z"/></g>
        <path class="wdt-scene-mouth" fill="none" stroke="#152133" stroke-width="1" d="M8 12v1h3v-1"/>
        <path class="wdt-scene-arm-left" fill="#8059ef" d="M2 10h3v2H2z"/><path class="wdt-scene-arm-right" fill="#52d9e2" d="M15 10h3v2h-3z"/>
    </svg></span>
    <?php else : ?><span class="wdt-tabella-character"></span><?php endif; ?>
    <span class="wdt-wizard-spark">✦</span>
</span>
<?php unset($wdtArtScenes, $wdtArtScene); ?>
