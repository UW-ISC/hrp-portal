<?php defined('ABSPATH') or die('Access denied.');
$wdtDashboardRefresh = isset($_GET['wdt_ui']) && is_string($_GET['wdt_ui']) && $_GET['wdt_ui'] === 'preview';
$wdtDashboardTabella = $wdtDashboardRefresh && !\WPDataTables\Plugin\DashboardChat::hidden();
$wdtHomeAi = $wdtDashboardTabella && class_exists('WPDataTables\\Services\\Ai\\AiService') ? new \WPDataTables\Services\Ai\AiService() : null;
$wdtHomeAiReady = $wdtHomeAi && current_user_can('manage_options') && $wdtHomeAi->isAvailable();
$wdtTabellaDashboard = true;
$wdtTabellaStatus = $wdtDashboardTabella ? (new \WPDataTables\Services\Tabella\ConnectionService())->status() : ['available'=>false];
$wdtGreetingUser = wp_get_current_user();
$wdtGreetingName = trim((string) $wdtGreetingUser->first_name);
if ($wdtGreetingName === '') $wdtGreetingName = $wdtGreetingUser->display_name;
$wdtGreetings = array_map(static function ($message) use ($wdtGreetingName) {
    return sprintf($message, $wdtGreetingName);
}, [
    __('Hi, %s. I’m Tabella AI, your WordPress data guide.', 'wpdatatables'),
    __('Hi, %s. Let’s dig into your data!', 'wpdatatables'),
    __('Welcome back, %s. What will your data reveal today?', 'wpdatatables'),
    __('%s, let’s turn your data into something useful.', 'wpdatatables'),
    __('Hi, %s. Ready to bring your data to life?', 'wpdatatables'),
    __('Good to see you, %s. What are we creating today?', 'wpdatatables'),
    __('%s, your next great table starts with an idea.', 'wpdatatables'),
    __('Hi, %s. Let’s make your data easier to understand.', 'wpdatatables'),
    __('Welcome back, %s. Let’s find the story in your data.', 'wpdatatables'),
    __('Hi, %s. Ready for a fresh look at your data?', 'wpdatatables'),
]);

// Render the chosen greeting on the server; JS only advances the next-visit counter.
$wdtGreetingCookie = 'wdt_tabella_greeting_' . get_current_blog_id() . '_' . (int) $wdtGreetingUser->ID . '_' . substr(md5(home_url()), 0, 8);
$wdtGreetingVisit = isset($_COOKIE[$wdtGreetingCookie]) && is_string($_COOKIE[$wdtGreetingCookie]) && preg_match('/^[0-9]{1,2}$/', $_COOKIE[$wdtGreetingCookie])
    ? ((int) $_COOKIE[$wdtGreetingCookie] % count($wdtGreetings)) : 0;

// Original code-native pixel illustration; decorative, with no network or canvas runtime.
$wdtRoleCharacter = static function ($role) {
    $wdtHand = in_array($role, ['healthy', 'attention'], true) ? 'M18 10h2V6h2v4h2v5h-6z' : 'M18 11h3V7h2v7h-5z';
    echo '<span class="wdt-role-character wdt-role-' . esc_attr($role) . '" aria-hidden="true"><svg viewBox="0 0 24 22" shape-rendering="crispEdges" focusable="false"><g class="wdt-pixel-body"><path fill="#8059ef" d="M6 3h10v2h2v11h-2v3H6v-3H4V5h2zM5 19h4v2H5zM13 19h4v2h-4z"/><path fill="#ec7ccc" d="M6 3h7v3H6zM4 6h7v4H4z"/><path fill="#52d9e2" d="M14 6h4v8h-4zM11 14h7v2h-7z"/><path fill="#bba5ff" d="M6 10h8v6H6z"/><g class="wdt-pixel-eyes"><path fill="white" d="M7 8h3v4H7zM13 8h3v4h-3z"/><path fill="#152133" d="M9 9h1v3H9zM13 9h1v3h-1z"/></g><path class="wdt-pixel-smile" fill="#152133" d="M9 14h5v1H9zM10 15h3v1h-3z"/><path class="wdt-pixel-hand" fill="#52d9e2" d="' . $wdtHand . '"/><path class="wdt-pixel-headset" fill="#283b65" d="M5 7V5h12v2H5zM3 7h3v6H3zM16 7h3v6h-3zM17 13v3h-5v-2h4v-1z"/><path class="wdt-pixel-spark" fill="#edbd70" d="M20 1h1v2h2v1h-2v2h-1V4h-2V3h2zM1 3h1v2h2v1H2v2H1V6H0V5h1z"/></g></svg></span>';
};
?>

<!-- .wdt-datatables-admin-wrap .wrap -->
<div class="wrap wdt-datatables-admin-wrap<?php echo $wdtDashboardRefresh ? ' wdt-browse-refresh wdt-dashboard-refresh' : ''; ?>" data-draft-scope="<?php echo esc_attr(get_current_blog_id() . '-' . get_current_user_id()); ?>" data-prompt-required="<?php esc_attr_e('Describe the table you would like to create.', 'wpdatatables'); ?>" data-storage-error="<?php esc_attr_e('Your browser could not keep this idea. Copy it, then open Create a table below.', 'wpdatatables'); ?>">
    <?php do_action('wpdatatables_admin_before_dashboard'); ?>

    <?php if ($wdtDashboardRefresh) : ?>
        <?php wp_nonce_field('wdtDashboardNonce', 'wdtNonce'); ?>
        <header class="wdt-browse-heading">
            <div class="wdt-browse-brand"><img src="<?php echo esc_url(WDT_ROOT_URL . 'assets/img/logo.svg'); ?>" alt="wpDataTables" /></div>
            <div class="wdt-header-tools"><button type="button" class="wdt-documentation" data-doc-page="dashboard_page"><?php esc_html_e('Documentation', 'wpdatatables'); ?></button><button type="button" class="wdt-theme-toggle" data-light-label="<?php esc_attr_e('Light mode', 'wpdatatables'); ?>" data-dark-label="<?php esc_attr_e('Dark mode', 'wpdatatables'); ?>" aria-label="<?php esc_attr_e('Dark mode', 'wpdatatables'); ?>"><span aria-hidden="true">◐</span> <span class="wdt-theme-label"><?php esc_html_e('Dark mode', 'wpdatatables'); ?></span></button><a class="wdt-classic-link wdt-chat-visibility" href="<?php echo esc_url(\WPDataTables\Plugin\DashboardChat::url(!$wdtDashboardTabella)); ?>"><?php echo $wdtDashboardTabella ? esc_html__('Hide Tabella AI', 'wpdatatables') : esc_html__('Show Tabella AI', 'wpdatatables'); ?></a><a class="wdt-classic-link" href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-dashboard&wdt_ui=classic')); ?>"><?php esc_html_e('Switch to classic', 'wpdatatables'); ?> ↗</a></div>
        </header>
        <?php if ($wdtDashboardTabella) : ?>
        <section class="wdt-ai-home" aria-labelledby="wdt-home-title">
            <div class="wdt-ai-home-brand"><span class="wdt-tabella-character" aria-hidden="true"></span><span><?php esc_html_e('Tabella AI', 'wpdatatables'); ?></span></div>
            <h1 id="wdt-home-title" data-greeting-cookie="<?php echo esc_attr($wdtGreetingCookie); ?>" data-next-greeting="<?php echo (int) (($wdtGreetingVisit + 1) % count($wdtGreetings)); ?>" data-cookie-path="<?php echo esc_attr(wp_parse_url(admin_url(), PHP_URL_PATH)); ?>"><?php echo esc_html($wdtGreetings[$wdtGreetingVisit]); ?></h1>
            <p class="wdt-ai-home-subtitle"><?php esc_html_e('Connect to remote databases and APIs, and create perfect data views for your website.', 'wpdatatables'); ?></p>
            <div class="wdt-main-chat">
                <?php include WDT_TEMPLATE_PATH . 'admin/tabella/conversation.inc.php'; ?>
            <form class="wdt-ai-start" action="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-constructor')); ?>" data-connected="<?php echo $wdtHomeAiReady ? 'true' : 'false'; ?>">
                <label class="screen-reader-text" for="wdt-home-prompt"><?php esc_html_e('Message Tabella AI', 'wpdatatables'); ?></label>
                <p class="wdt-setup-invitation" <?php echo $wdtHomeAiReady ? 'hidden' : ''; ?>><?php esc_html_e('Click “Set up Tabella AI” below to get me started.', 'wpdatatables'); ?></p>
                <textarea <?php echo $wdtHomeAiReady ? '' : 'hidden disabled'; ?> id="wdt-home-prompt" maxlength="4000" rows="2" placeholder="<?php esc_attr_e('Reply to Tabella AI…', 'wpdatatables'); ?>"></textarea>
                <div class="wdt-ai-composer-actions"><a class="wdt-data-start" href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-constructor')); ?>"><?php esc_html_e('+ Use a file or link', 'wpdatatables'); ?></a><label class="wdt-chat-model-label" <?php echo $wdtHomeAiReady ? '' : 'hidden'; ?>><span class="screen-reader-text"><?php esc_html_e('Text model', 'wpdatatables'); ?></span><select class="wdt-chat-model" aria-label="<?php esc_attr_e('Text model', 'wpdatatables'); ?>"></select></label><button type="submit" class="btn btn-primary"><?php echo $wdtHomeAiReady ? esc_html__('Send message', 'wpdatatables') : esc_html__('Set up Tabella AI', 'wpdatatables'); ?> →</button></div>
                <p class="wdt-ai-draft-status" role="status" aria-live="polite"></p>
            </form></div>
            <div class="wdt-ai-connection-line"><span class="wdt-connection-dot<?php echo $wdtHomeAiReady ? ' is-ready' : ''; ?>" aria-hidden="true"></span><span class="wdt-connection-status-text"><?php echo !empty($wdtTabellaStatus['verified']) ? esc_html__('Provider verified', 'wpdatatables') : ($wdtHomeAiReady ? esc_html__('Provider connected', 'wpdatatables') : esc_html__('Provider not enabled', 'wpdatatables')); ?></span><button type="button" class="wdt-setup-toggle" aria-controls="wdt-ai-setup" aria-expanded="false"><?php esc_html_e('Connection settings', 'wpdatatables'); ?></button></div>
            <div id="wdt-ai-setup" class="wdt-ai-setup" hidden tabindex="-1">
                <?php include WDT_TEMPLATE_PATH . 'admin/tabella/setup.inc.php'; ?>
            </div>
            <nav class="wdt-home-manual" aria-label="<?php esc_attr_e('Create without AI', 'wpdatatables'); ?>"><span><?php esc_html_e('Prefer to start yourself?', 'wpdatatables'); ?></span><a href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-constructor')); ?>"><?php esc_html_e('Create a table', 'wpdatatables'); ?> →</a><a href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-chart-wizard')); ?>"><?php esc_html_e('Create a chart', 'wpdatatables'); ?> →</a></nav>
        </section>
        <?php else : ?>
        <section class="wdt-ai-home wdt-ai-home--manual" aria-labelledby="wdt-home-title">
            <h1 id="wdt-home-title"><?php echo esc_html(sprintf(__('Welcome back, %s.', 'wpdatatables'), $wdtGreetingName)); ?></h1>
            <p class="wdt-ai-home-subtitle"><?php esc_html_e('Create tables and charts for your website.', 'wpdatatables'); ?></p>
            <nav class="wdt-home-manual" aria-label="<?php esc_attr_e('Create', 'wpdatatables'); ?>"><a href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-constructor')); ?>"><?php esc_html_e('Create a table', 'wpdatatables'); ?> →</a><a href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-chart-wizard')); ?>"><?php esc_html_e('Create a chart', 'wpdatatables'); ?> →</a></nav>
        </section>
        <?php endif; ?>
        <div class="wdt-browse-notices"></div>
    <?php else : ?>
        <a class="wdt-try-refresh" href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-dashboard&wdt_ui=preview')); ?>"><?php esc_html_e('Try the new design', 'wpdatatables'); ?> →</a>
    <?php endif; ?>

    <!-- .container -->
    <div class="container wdt-dashboard">

        <?php if (!$wdtDashboardRefresh) : ?>
        <!-- .row -->
        <div class="row">

            <div class="card plugin-dashboard">
                <?php wp_nonce_field('wdtDashboardNonce', 'wdtNonce'); ?>
                <div class="card-header wdt-admin-card-header ch-alt">
                    <img id="wpdt-inline-logo"
                         src="<?php echo WDT_ROOT_URL; ?>assets/img/logo.svg"/>
                    <h2>
                        <span style="display: none">wpDataTables Dashboard</span>
                        <?php esc_html_e('Dashboard', 'wpdatatables'); ?>
                    </h2>
                    <ul class="actions">
                        <li>
                            <button class="btn btn-default btn-icon-text wdt-documentation"
                                    data-doc-page="dashboard_page">
                                <i class="wpdt-icon-file-thin"></i>
                                <?php esc_html_e('View Documentation', 'wpdatatables'); ?>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

        </div>
        <!-- /.row -->
        <div class="row">
            <div class="col-sm-12 p-l-0 p-r-0">
                <div class="card wdt-welcome-card">
                    <div class="card-body card-padding">
                        <div class="col-sm-7 pull-left p-t-20 p-l-20 p-b-20">
                            <img src="<?php echo WDT_ASSETS_PATH; ?>img/wave.png" style="width: 32px;height: 32px;"
                                 alt="">
                            <h1 class="p-0 m-t-0 m-b-4">
                                <?php esc_html_e('Welcome, ', 'wpdatatables');
                                if (wp_get_current_user()->user_firstname != '' && wp_get_current_user()->user_lastname != '') {
                                    echo wp_get_current_user()->user_firstname . ' ' . wp_get_current_user()->user_lastname . '!';
                                } else if (wp_get_current_user()->user_firstname != '') {
                                    echo wp_get_current_user()->user_firstname . '!';
                                } else {
                                    echo wp_get_current_user()->user_login . '!';
                                }
                                ?>

                            </h1>
                            <p class="wpdt-text wpdt-font">   <?php esc_html_e('Congratulations! You are about to use the most powerful WordPress table plugin -  wpDataTables is designed to make the process of data representation and interaction quick, easy and effective.', 'wpdatatables'); ?></p>
                            <a href="<?php echo admin_url('admin.php?page=wpdatatables-constructor'); ?>"
                               class="btn btn-primary">
                                <i class="wpdt-icon-table"></i>
                                <?php esc_html_e('Create a Table', 'wpdatatables'); ?></a>
                            <a href="<?php echo admin_url('admin.php?page=wpdatatables-chart-wizard'); ?>"
                               class="btn btn-primary">
                                <i class="wpdt-icon-chart-line"></i>
                                <?php esc_html_e('Create a Chart', 'wpdatatables'); ?></a>

                            <?php if (get_option('wdtGettingStartedPageStatus') != 1) { ?>
                                <a href="<?php echo admin_url('admin.php?page=wpdatatables-getting-started'); ?>"
                                   class="wdt-link-tutorials">
                                    <?php esc_html_e('I need help, show me tutorials', 'wpdatatables'); ?></a>
                            <?php } ?>

                        </div>
                        <div class="col-sm-5 pull-right text-right">
                            <img class="img-responsive wdt-welcome-img"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/dashboard/dashboard-welcome.svg"
                                 alt="Welcome message">
                        </div>
                        <div class="clear"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <?php do_action('wpdatatables_admin_after_dashboard_welcome'); ?>
        <div class="row">
            <div class="col-sm-6 card-columns p-r-12 p-l-0">
                <div class="card wdt-table-card">
                    <div class="card-header">
                        <<?php echo $wdtDashboardRefresh ? 'h2' : 'div'; ?> class="wdt-card-header-title">
                            <i class="wpdt-icon-table"></i>
                            <?php esc_html_e('Tables', 'wpdatatables'); ?>
                        </<?php echo $wdtDashboardRefresh ? 'h2' : 'div'; ?>>
                        <ul class="actions">
                            <li>
                                <button class="wdt-card-header-button">
                                    <?php $tableCount = WDTTools::getTablesCount('table');
                                    if ($tableCount == 0) {
                                        ?>
                                        <a href="<?php echo admin_url('admin.php?page=wpdatatables-constructor'); ?>">
                                            <?php esc_html_e('Create Table', 'wpdatatables'); ?>
                                        </a>
                                    <?php } else { ?>
                                        <a href="<?php echo admin_url('admin.php?page=wpdatatables-administration'); ?>">
                                            <?php esc_html_e('Browse all tables', 'wpdatatables'); ?>
                                        </a>
                                    <?php } ?>
                                </button>
                            </li>
                        </ul>
                    </div>

                    <?php if ($tableCount == 0) { ?>
                        <div class="card-body wpdt-flex card-padding wdt-empty">
                            <div class="wdt-table-count text-center">
                                <span class="wdt-table-count-number"> <?php echo esc_html($tableCount); ?></span>
                                <p><?php esc_html_e('Created', 'wpdatatables'); ?></p>
                            </div>
                            <div class="wdt-table-message">
                                <p><?php esc_html_e('You have no tables created.', 'wpdatatables'); ?></p>
                                <?php if (get_option('wdtGettingStartedPageStatus') != 1) { ?>
                                    <a href="<?php echo admin_url('admin.php?page=wpdatatables-tutorials'); ?>">
                                        <?php esc_html_e('View tutorials', 'wpdatatables'); ?>
                                    </a>
                                <?php } ?>
                            </div>
                            <div class="clear"></div>
                        </div>
                    <?php } else {
                        $lastTableData = WDTTools::getLastTableData('table');
                        $tableType = WDTTools::getConvertedTableType($lastTableData->table_type);
                        $simpleType = $lastTableData->table_type == 'simple' ? '&simple' : '';
                        $ivyType = $lastTableData->table_type == 'ivyforms' ? '=ivyforms': '';
                        ?>
                        <div class="card-body wpdt-flex card-padding">
                            <div class="wdt-table-count text-center">
                                <span class="wdt-table-count-number"><a
                                            href="<?php echo admin_url('admin.php?page=wpdatatables-administration'); ?>"> <?php echo $tableCount; ?></a></span>
                                <p><?php esc_html_e('Created', 'wpdatatables'); ?></p>
                            </div>
                            <div class="wdt-table-last-created">
                                <a href="admin.php?page=wpdatatables-constructor&source<?php echo $simpleType . $ivyType ?>&table_id=<?php echo (int)$lastTableData->id; ?>"
                                   class="wdt-table-link">
                                    <?php echo esc_html($lastTableData->title) ?>
                                </a>
                                <span class="wdt-table-type"><?php echo $tableType; ?></span>
                                <div id="wpdt-shortcode-container" class="pull-right">
                                    <a class="wdt-copy-shortcode" data-toggle="tooltip" data-shortcode-type="last-table"
                                       data-placement="top" title=""
                                       data-original-title="<?php esc_attr_e('Click to copy shortcode', 'wpdatatables'); ?>">
                                        <i class="wpdt-icon-copy"></i>
                                    </a>
                                    <span id="wdt-last-table-shortcode-id">[wpdatatable id=<?php echo (int)$lastTableData->id; ?>]</span>
                                </div>
                                <p><?php esc_html_e('Latest table created.', 'wpdatatables'); ?></p>
                                <div class="clear"></div>
                            </div>
                        </div>
                    <?php } ?>

                </div>
                <div class="card wdt-chart-card">
                    <div class="card-header">
                        <div class="wdt-card-header-title">
                            <i class="wpdt-icon-chart-line"></i>
                            <?php esc_html_e('Charts', 'wpdatatables'); ?>
                        </div>
                        <ul class="actions">
                            <li>
                                <button class="wdt-card-header-button">
                                    <?php $tableChartsCount = WDTTools::getTablesCount('chart');
                                    if ($tableChartsCount == 0) {
                                        ?>
                                        <a href="<?php echo admin_url('admin.php?page=wpdatatables-chart-wizard'); ?>">
                                            <?php esc_html_e('Create a Chart', 'wpdatatables'); ?>
                                        </a>
                                    <?php } else { ?>
                                        <a href="<?php echo admin_url('admin.php?page=wpdatatables-charts'); ?>">
                                            <?php esc_html_e('Browse all charts', 'wpdatatables'); ?>
                                        </a>
                                    <?php } ?>
                                </button>
                            </li>
                        </ul>
                    </div>

                    <?php if ($tableChartsCount == 0) { ?>
                        <div class="card-body wpdt-flex card-padding wdt-empty">
                            <div class="wdt-chart-count text-center">
                                <span class="wdt-chart-count-number"> <?php echo (int)$tableChartsCount; ?></span>
                                <p><?php esc_html_e('Created', 'wpdatatables'); ?></p>
                            </div>
                            <div class="wdt-chart-message">
                                <p><?php esc_html_e('You have no charts created.', 'wpdatatables'); ?></p>
                                <?php if (get_option('wdtGettingStartedPageStatus') != 1) { ?>
                                    <a href="<?php echo admin_url('admin.php?page=wpdatatables-tutorials'); ?>">
                                        <?php esc_html_e('View tutorials', 'wpdatatables'); ?>
                                    </a>
                                <?php } ?>
                            </div>
                            <div class="clear"></div>
                        </div>
                    <?php } else {
                        $lastChartData = WDTTools::getLastTableData('chart');
                        ?>
                        <div class="card-body wpdt-flex card-padding">
                            <div class="wdt-chart-count text-center">
                                <span class="wdt-chart-count-number"> <a
                                            href="<?php echo admin_url('admin.php?page=wpdatatables-charts'); ?>"><?php echo (int)$tableChartsCount; ?></a></span>
                                <p><?php esc_html_e('Created', 'wpdatatables'); ?></p>
                            </div>
                            <div class="wdt-chart-last-created">
                                <a href="admin.php?page=wpdatatables-chart-wizard&chart_id=<?php echo (int)$lastChartData->id; ?>&engine=<?php esc_attr_e($lastChartData->engine); ?>"
                                   class="wdt-chart-link">
                                    <?php echo esc_html($lastChartData->title) ?>
                                </a>
                                <span class="wdt-chart-engine"><?php echo ucfirst(esc_html($lastChartData->engine)) ?></span>
                                <div id="wpdt-shortcode-container" class="pull-right">
                                    <a class="wdt-copy-shortcode" data-toggle="tooltip" data-shortcode-type="last-chart"
                                       data-placement="top" title=""
                                       data-original-title="<?php esc_attr_e('Click to copy shortcode', 'wpdatatables'); ?>">
                                        <i class="wpdt-icon-copy"></i>
                                    </a>
                                    <span id="wdt-last-chart-shortcode-id">[wpdatachart id=<?php echo (int)$lastChartData->id; ?>]</span>
                                </div>
                                <p><?php esc_html_e('Latest chart created.', 'wpdatatables'); ?></p>
                                <div class="clear"></div>
                            </div>
                        </div>
                    <?php } ?>

                </div>
                <div class="card wdt-support-card">
                    <?php if ($wdtDashboardRefresh) $wdtRoleCharacter('support'); ?>
                    <div class="card-body card-padding">
                        <div class="col-sm-12 p-l-0 p-r-0">
                            <div class="col-sm-6 p-l-12 p-b-12 p-t-12 p-r-0 pull-left">
                                <h4 class="wdt-card-header-title m-t-0 m-b-4">
                                    <?php esc_html_e('Need help? ', 'wpdatatables'); ?>
                                </h4>
                                <p class="wpdt-text wpdt-font">
                                    <?php esc_html_e('We provide professional support to all our users via our ticketing system.'); ?></p>
                                <a href="<?php echo admin_url('admin.php?page=wpdatatables-support'); ?>"
                                   class="btn btn-primary">
                                    <?php esc_html_e('Visit Support Center', 'wpdatatables'); ?></a>
                            </div>
                        </div>
                        <div class="clear"></div>
                    </div>
                </div>
                <div class="card wdt-changelog-card">
                    <div class="card-header">
                        <div class="wdt-card-header-title">
                            <i class="wpdt-icon-file"></i>
                            <?php esc_html_e('Changelog', 'wpdatatables'); ?>
                        </div>
                        <ul class="actions">
                            <li>
                                <button class="wdt-card-header-button">
                                    <a href="https://wpdatatables.com/help/whats-new-changelog/" target="_blank">
                                        <?php esc_html_e('View Changelog', 'wpdatatables'); ?>
                                    </a>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="card-body card-padding">
                        <p class="wpdt-text wpdt-font m-b-4"> <?php esc_html_e('You are currently using ', 'wpdatatables'); ?>
                            <span class="f-600">
                                <?php esc_html_e('Version ', 'wpdatatables');
                                echo WDT_CURRENT_VERSION; ?>
                                 </span>
                        </p>
                        <p class="wpdt-text wpdt-font m-b-18">
                            New update with improvements and bug fixes:
                        </p>
                        <div class="alert alert-info m-b-0" role="alert">
                            <i class="wpdt-icon-info-circle-full"></i>
                            <ul>
                                <li><strong>Improvement:</strong> Updated the bundled MCP Adapter to 0.7.4, which removes the WooCommerce notice about an outdated MCP Adapter and the WP-CLI 3.0 warning about the --user option.</li>
                                <li><strong>BugFix:</strong> Fixed a security issue where MCP and Tabella AI ignored per-table View restrictions for users with a global List tables permission.</li>
                                <li><strong>BugFix:</strong> Fixed the one-time access rules migration loading every user on each request, which made sites with many users return an error on every page.</li>
                                <li><strong>BugFix:</strong> Fixed a PHP fatal error on the whole page when the source of an XML table timed out or could not be reached. The table now shows an error.</li>
                                <li><strong>BugFix:</strong> Fixed Hidden (Dynamic) columns losing their column type after every plugin activation or update.</li>
                                <li><strong>BugFix:</strong> Fixed SQL placeholder values that contain parentheses or apostrophes being emptied.</li>
                                <li><strong>BugFix:</strong> Fixed PHP fatal errors in server-side WP Query and WooCommerce tables when filtering the ID or Comment Count column with comma-separated Include IDs, or typing a date in a Date column filter.</li>
                                <li><strong>BugFix:</strong> Fixed a failed "Replace the entire table" import deleting all table data and column settings. The table is now restored.</li>
                                <li><strong>BugFix:</strong> Fixed webhooks for row created, updated and deleted events, which were sent only by the Test button.</li>
                                <li><strong>BugFix:</strong> Fixed Gravity Forms and other add-on tables with server-side processing and "Limit editing to own data only" not loading since 9.0.</li>
                                <li><strong>BugFix:</strong> Fixed the selectbox dropdown in the Edit entry modal of the redesigned admin being cut off by the modal.</li>
                                <li><strong>BugFix:</strong> Fixed a PHP fatal error on Master-Detail details pages opened with the GET sender.</li>
                            </ul>
                        </div>

                    </div>
                </div>
            </div>
            <div class="col-sm-6 card-columns p-l-12 p-r-0">
                <div class="card wdt-store-login-card">
                    <div class="card-header ">
                        <div class="wdt-card-header-title">
                            <?php esc_html_e('You are a premium user!', 'wpdatatables'); ?>
                        </div>
                        <ul class="actions">
                            <li class="m-b-0">
                                <button class="wdt-card-header-link">
                                    <a href="https://store.melograno.io/login" target="_blank">
                                        <?php esc_html_e('Manage your subscriptions', 'wpdatatables'); ?>
                                    </a>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="card-body card-padding">
                        <?php if ($wdtDashboardRefresh) $wdtRoleCharacter('premium'); ?>
                        <h5 class="card-title"><?php esc_html_e('Thank you for choosing wpDataTables Premium', 'wpdatatables'); ?></h5>
                        <p class="card-text m-b-0">
                            <?php esc_html_e('Enjoy using our premium features and professional support that we provide through our ', 'wpdatatables'); ?>
                            <a href="https://store.melograno.io/"
                               target="_blank"><?php esc_html_e(' store.'); ?></a>
                        </p>
                    </div>
                </div>
                <div class="card wdt-settings-card">
                    <div class="card-header">
                        <div class="wdt-card-header-title">
                            <i class="wpdt-icon-wrench"></i>
                            <?php esc_html_e('Settings', 'wpdatatables'); ?>
                        </div>
                        <ul class="actions">
                            <li>
                                <button class="wdt-card-header-button">
                                    <a href="<?php echo admin_url('admin.php?page=wpdatatables-settings'); ?>">
                                        <?php esc_html_e('Configure', 'wpdatatables'); ?>
                                    </a>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="card-body card-padding">
                        <p class="wpdt-text wpdt-font">
                            <?php esc_html_e('Basic system info:', 'wpdatatables'); ?>
                            <?php if ($wdtDashboardRefresh) {
                                global $wpdb;
                                // Tracking consent is a preference, not a system-health failure.
                                $wdtSystemHealthy = version_compare(WDT_PHP_SERVER_VERSION, WDT_REQUIRED_PHP_VERSION, '>=') && version_compare($wpdb->db_version(), '5.0.0', '>') && class_exists('ZipArchive') && extension_loaded('curl');
                                $wdtRoleCharacter($wdtSystemHealthy ? 'healthy' : 'attention');
                            } ?>
                        </p>
                        <ul class="m-b-0">
                            <li><span><?php esc_html_e('PHP', 'wpdatatables'); ?></span>
                                <?php if (version_compare(WDT_PHP_SERVER_VERSION, WDT_REQUIRED_PHP_VERSION, '>=')) { ?>
                                    <i class="wpdt-icon-check-circle-full"></i>
                                <?php } else { ?>
                                    <i class="wpdt-icon-times-circle-full"></i>
                                <?php } ?>
                            </li>
                            <li><span><?php esc_html_e('MySQL', 'wpdatatables'); ?></span>
                                <?php global $wpdb;
                                if (version_compare($wpdb->db_version(), '5.0.0', '>')) { ?>
                                    <i class="wpdt-icon-check-circle-full"></i>
                                <?php } else { ?>
                                    <i class="wwpdt-icon-times-circle-full"></i>
                                <?php } ?>
                            </li>
                            <li>
                                <span>
                                   <?php esc_html_e('Zip extension ', 'wpdatatables'); ?>
                                </span>
                                <?php if (class_exists('ZipArchive')) { ?>
                                    <i class="wpdt-icon-check-circle-full"></i>
                                <?php } else { ?>
                                    <i class="wpdt-icon-times-circle-full"></i>
                                <?php } ?>
                            </li>
                            <li>
                                <span>
                                    <?php esc_html_e('Curl extension ', 'wpdatatables'); ?>
                                </span>
                                <?php
                                if (extension_loaded('curl')) { ?>
                                    <i class="wpdt-icon-check-circle-full"></i>
                                <?php } else { ?>
                                    <i class="wpdt-icon-times-circle-full"></i>
                                <?php } ?>
                            </li>
                            <li>
                                <span>
                                    <?php esc_html_e('Usage tracking', 'wpdatatables'); ?>
                                </span>
                                <?php
                                $wdtUsageTrackingEnabled = \WPDT\Melograno\UsageTracker\Core\UsageTracker::isConsentEnabled(
                                    new \WPDT\Melograno\UsageTracker\Collectors\Plugin\WpDataTablesCollector()
                                );
                                if ($wdtUsageTrackingEnabled) { ?>
                                    <i class="wpdt-icon-check-circle-full"></i>
                                <?php } else { ?>
                                    <i class="wpdt-icon-times-circle-full"></i>
                                <?php } ?>
                            </li>
                        </ul>
                        <p class="wdt-link pull-right m-b-0">
                            <a href="<?php echo admin_url('admin.php?page=wpdatatables-system-info'); ?>">
                                <?php esc_html_e('View Full System Info', 'wpdatatables'); ?></a></p>
                        <div class="clear"></div>
                    </div>

                </div>
                <div class="card wdt-blog-card">
                    <div class="card-header">
                        <div class="wdt-card-header-title">
                            <i class="wpdt-icon-bullhorn-full"></i>
                            <?php esc_html_e('News Blog', 'wpdatatables'); ?>
                        </div>
                    </div>
                    <div class="card-body card-padding">
                        <p class="wpdt-text">
                            <?php esc_html_e('Checkout useful articles from wpdatatables.com', 'wpdatatables'); ?>
                        </p>
                        <ul>

                            <?php
                            if (extension_loaded('xml') && extension_loaded('dom') && ini_get('allow_url_fopen')) {
                                $rss = new DOMDocument();
                                @$rss->load('https://wpdatatables.com/feed/');
                                if ($rss) {
                                    $feed = array();
                                    foreach ($rss->getElementsByTagName('item') as $node) {
                                        $item = array(
                                            'title' => $node->getElementsByTagName('title')->item(0)->nodeValue,
                                            'link' => $node->getElementsByTagName('link')->item(0)->nodeValue
                                        );
                                        $feed[] = $item;
                                    }
                                    $limit = 4;
                                    if (!empty($feed)) {
                                        for ($x = 0; $x < $limit; $x++) {
                                            $title = str_replace(' & ', ' &amp; ', $feed[$x]['title']);
                                            $link = $feed[$x]['link'];
                                            echo ' <li> <a href="' . esc_url($link) . '" title="' . esc_attr($title) . '" class="card-link" target="_blank">' . esc_html($title) . '<i class="wpdt-icon-external-link-square-alt"></i></a></li>';
                                        }
                                    } else { ?>
                                        <li><a href="https://wpdatatables.com/how-to-create-the-premier-league-table/"
                                               title="How to create the Premier League table for your site"
                                               class="card-link" target="_blank">How to create the Premier League table
                                                for your site<i class="wpdt-icon-external-link-square-alt"></i></a></li>
                                        <li><a href="https://wpdatatables.com/charts-vs-tables/"
                                               title="Charts Vs Tables or When to Use One Over the Other"
                                               class="card-link" target="_blank">Charts Vs Tables or When to Use One
                                                Over the Other<i class="wpdt-icon-external-link-square-alt"></i></a>
                                        </li>
                                        <li><a href="https://wpdatatables.com/scan-wordpress-database-for-malware/"
                                               title="How to Scan The WordPress Database For Malware" class="card-link"
                                               target="_blank">How to Scan The WordPress Database For Malware<i
                                                        class="wpdt-icon-external-link-square-alt"></i></a></li>
                                        <li><a href="https://wpdatatables.com/wordpress-database-cleanup/"
                                               title="How to Do a WordPress Database Cleanup" class="card-link"
                                               target="_blank">How to Do a WordPress Database Cleanup<i
                                                        class="wpdt-icon-external-link-square-alt"></i></a></li>
                                    <?php }

                                } else { ?>
                                    <li><a href="https://wpdatatables.com/how-to-create-the-premier-league-table/"
                                           title="How to create the Premier League table for your site"
                                           class="card-link" target="_blank">How to create the Premier League table for
                                            your site<i class="wpdt-icon-external-link-square-alt"></i></a></li>
                                    <li><a href="https://wpdatatables.com/charts-vs-tables/"
                                           title="Charts Vs Tables or When to Use One Over the Other" class="card-link"
                                           target="_blank">Charts Vs Tables or When to Use One Over the Other<i
                                                    class="wpdt-icon-external-link-square-alt"></i></a></li>
                                    <li><a href="https://wpdatatables.com/scan-wordpress-database-for-malware/"
                                           title="How to Scan The WordPress Database For Malware" class="card-link"
                                           target="_blank">How to Scan The WordPress Database For Malware<i
                                                    class="wpdt-icon-external-link-square-alt"></i></a></li>
                                    <li><a href="https://wpdatatables.com/wordpress-database-cleanup/"
                                           title="How to Do a WordPress Database Cleanup" class="card-link"
                                           target="_blank">How to Do a WordPress Database Cleanup<i
                                                    class="wpdt-icon-external-link-square-alt"></i></a></li>
                                <?php }

                            } else { ?>
                                <li><a href="https://wpdatatables.com/how-to-create-the-premier-league-table/"
                                       title="How to create the Premier League table for your site" class="card-link"
                                       target="_blank">How to create the Premier League table for your site<i
                                                class="wpdt-icon-external-link-square-alt"></i></a></li>
                                <li><a href="https://wpdatatables.com/charts-vs-tables/"
                                       title="Charts Vs Tables or When to Use One Over the Other" class="card-link"
                                       target="_blank">Charts Vs Tables or When to Use One Over the Other<i
                                                class="wpdt-icon-external-link-square-alt"></i></a></li>
                                <li><a href="https://wpdatatables.com/scan-wordpress-database-for-malware/"
                                       title="How to Scan The WordPress Database For Malware" class="card-link"
                                       target="_blank">How to Scan The WordPress Database For Malware<i
                                                class="wpdt-icon-external-link-square-alt"></i></a></li>
                                <li><a href="https://wpdatatables.com/wordpress-database-cleanup/"
                                       title="How to Do a WordPress Database Cleanup" class="card-link" target="_blank">How
                                        to Do a WordPress Database Cleanup<i
                                                class="wpdt-icon-external-link-square-alt"></i></a></li>
                            <?php } ?>
                        </ul>
                        <div class="clear"></div>
                        <div class="wdt-subscribe">
                            <div class="wdt-subscribe-message">
                                <i class="wpdt-icon-envelope"></i>
                                <p class="wpdt-text"><?php esc_html_e('Never miss notifications about new cool features, promotions,
                                    giveaways or freebies – subscribe to our newsletter! Join 3000+ subscribers. We send
                                    about 1 message per month and never spam!', 'wpdatatables'); ?> </p>
                            </div>
                            <div class="wdt-subscribe-form">
                                <div id="form-acm_31408"></div>
                                <script type="text/javascript"
                                        src="https://acumbamail.com/newform/dynamic/js/ET8rshmNeLvQox6J8U99sSJZ8B1DZo1mhOgs408R0mHYiwgmM/31408/"></script>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-sm-12 p-l-0 p-r-0">
                <h4 class="wdt-row-title text-center">
                    <?php esc_html_e('wpDataTables Addons', 'wpdatatables'); ?></h4>
                <p class="text-center wdt-row-desc">
                    <?php esc_html_e('While wpDataTables itself provides quite a large amount of features and unlimited customisation, flexibility, you can achieve even more with our premium addons.', 'wpdatatables'); ?>
                    <br>
                    <?php esc_html_e('(except Forminator Forms integration which is free and can be used with Lite version as well, all others requires wpDataTables Premium version)', 'wpdatatables'); ?>
                </p>
            </div>
        </div>
        <div class="row">
            <div class="col-1-4 col-md-6 col-xs-12 p-l-0">
                <div class="card wdt-addons-card">
                    <div class="thumbnail">
                        <div class="ribbon"><span><?php esc_html_e('Free', 'wpdatatables'); ?></span></div>
                        <div class="wpdt-addons-desc text-center">
                            <img class="img-responsive"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/addons/forminator-forms-logo.png"
                                 alt="">
                        </div>
                        <h4 class="text-center">
                            <?php esc_html_e('Forminator Forms integration for wpDataTables', 'wpdatatables'); ?>
                        </h4>
                        <div class="caption p-0">
                            <p class="text-center">
                                <?php esc_html_e('Tool that adds "Forminator Form" as a new table type and allows you to create wpDataTables from Forminator Forms submissions.', 'wpdatatables'); ?>
                            </p>
                        </div>
                        <?php if (!defined('WDT_FRF_ROOT_PATH')) { ?>
                            <div class="wdt-addons-links text-center">
                                <button id="wdt-forminator-integration" class="btn btn-icon-text btn-primary">
                                    <a href="https://downloads.wordpress.org/plugin/wpdatatables-forminator.zip"
                                       class="" role="button">
                                        <i class="wpdt-icon-file-download m-r-5"></i><?php esc_html_e('Download', 'wpdatatables'); ?>
                                    </a>
                                </button>
                                <a href="https://wordpress.org/plugins/wpdatatables-forminator/" target="_blank"
                                   class="wdt-addons-find-out-more"
                                   role="button"><?php esc_html_e('Learn more', 'wpdatatables'); ?></a>
                                <div class="clear"></div>
                            </div>
                        <?php } else { ?>
                            <div class="wdt-addons-links text-center">
                                <button class="wdt-plugin-installed btn btn-icon-text btn-primary">
                                    <i class="wpdt-icon-check-full m-r-5"></i>
                                    <?php esc_html_e('Installed', 'wpdatatables'); ?>
                                </button>
                                <div class="clear"></div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <div class="col-1-4 col-md-6 col-xs-12 p-l-0">
                <div class="card wdt-addons-card">
                    <div class="thumbnail">
                        <div class="wpdt-addons-desc text-center">
                            <img class="img-responsive"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/addons/master-detail-logo.png"
                                 alt="">
                        </div>
                        <h4 class="text-center">
                            <?php esc_html_e('Master Detail Tables for wpDataTables', 'wpdatatables'); ?>
                        </h4>
                        <div class="caption p-0">
                            <p class="text-center">
                                <?php esc_html_e('A wpDataTables addon which allows showing additional details for a specific row in a popup or a separate page or post.', 'wpdatatables'); ?>
                            </p>
                        </div>
                        <?php if (!defined('WDT_MD_ROOT_PATH')) { ?>
                            <div class="wdt-addons-links text-center">
                                <button id="wdt-master-detail"
                                        class="btn btn-icon-text btn-primary wdt-checkout-button"
                                        onclick=" window.open('https://wpdatatables.com/addons/?utm_source=wpdt-premium&amp;utm_medium=addons&amp;utm_content=wpdt&amp;utm_campaign=wpdt','_blank')">
                                    <i class="wpdt-icon-shopping-bag"></i>
                                    <?php esc_html_e('Purchase', 'wpdatatables'); ?>
                                </button>
                                <a href="https://wpdatatables.com/documentation/addons/master-detail-tables/?utm_source=wpdt-admin&amp;utm_medium=addons&amp;utm_campaign=wpdt&amp;utm_content=wpdt"
                                   target="_blank" rel="nofollow" class="wdt-addons-find-out-more" role="button">
                                    <?php esc_html_e('Learn more', 'wpdatatables'); ?>
                                </a>
                                <div class="clear"></div>
                            </div>
                        <?php } else { ?>
                            <div class="wdt-addons-links text-center">
                                <button class="wdt-plugin-installed btn btn-icon-text btn-primary">
                                    <i class="wpdt-icon-check-full"></i>
                                    <?php esc_html_e('Installed', 'wpdatatables'); ?>
                                </button>
                                <div class="clear"></div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <div class="col-1-4 p-l-0 col-md-6 col-xs-12">
                <div class="card wdt-addons-card">
                    <div class="thumbnail">
                        <div class="wpdt-addons-desc text-center">
                            <img class="img-responsive"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/addons/powerful-filters-logo.png"
                                 alt="">
                        </div>
                        <h4 class="text-center">
                            <?php esc_html_e('Powerful Filters for wpDataTables', 'wpdatatables'); ?>
                        </h4>
                        <div class="caption p-0">
                            <p class="text-center">
                                <?php esc_html_e('An add-on for wpDataTables that provides powerful filtering features: cascade filtering, applying filters on button click, hide table before filtering.', 'wpdatatables'); ?>
                            </p>
                        </div>
                        <?php if (!defined('WDT_PF_ROOT_PATH')) { ?>
                            <div class="wdt-addons-links text-center">
                                <button id="wdt-powerful-filters"
                                        class="btn btn-icon-text btn-primary wdt-checkout-button"
                                        onclick=" window.open('https://wpdatatables.com/addons/?utm_source=wpdt-premium&amp;utm_medium=addons&amp;utm_content=wpdt&amp;utm_campaign=wpdt','_blank')">
                                    <i class="wpdt-icon-shopping-bag"></i>
                                    <?php esc_html_e('Purchase', 'wpdatatables'); ?>
                                </button>
                                <a href="https://wpdatatables.com/powerful-filtering/?utm_source=wpdt-admin&amp;utm_medium=addons&amp;utm_campaign=wpdt&amp;utm_content=wpdt"
                                   target="_blank" class="wdt-addons-find-out-more" role="button">
                                    <?php esc_html_e('Learn more', 'wpdatatables'); ?>
                                </a>
                                <div class="clear"></div>
                            </div>
                        <?php } else { ?>
                            <div class="wdt-addons-links text-center">
                                <button class="wdt-plugin-installed btn btn-icon-text btn-primary">
                                    <i class="wpdt-icon-check-full"></i>
                                    <?php esc_html_e('Installed', 'wpdatatables'); ?>
                                </button>
                                <div class="clear"></div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <div class="col-1-4 p-l-0 col-md-6 col-xs-12">
                <div class="card wdt-addons-card">
                    <div class="thumbnail">
                        <div class="wpdt-addons-desc text-center">
                            <img class="img-responsive"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/addons/report-builder-logo.png" alt="">
                        </div>
                        <h4 class="text-center">
                            <?php esc_html_e('Report Builder', 'wpdatatables'); ?>
                        </h4>
                        <div class="caption p-0">
                            <p class="text-center">
                                <?php esc_html_e('A unique tool that allows you to generate almost any Word DOCX and Excel XLSX documents filled in with actual data from your database.', 'wpdatatables'); ?>
                            </p>
                        </div>
                        <?php if (!defined('WDT_RB_ROOT_PATH')) { ?>
                            <div class="wdt-addons-links text-center">
                                <button id="reportbuilder"
                                        class="btn btn-icon-text btn-primary wdt-checkout-button"
                                        onclick=" window.open('https://wpdatatables.com/addons/?utm_source=wpdt-premium&amp;utm_medium=addons&amp;utm_content=wpdt&amp;utm_campaign=wpdt','_blank')">
                                    <i class="wpdt-icon-shopping-bag"></i>
                                    <?php esc_html_e('Purchase', 'wpdatatables'); ?>
                                </button>
                                <a href="http://wpreportbuilder.com?utm_source=wpdt" target="_blank"
                                   class="wdt-addons-find-out-more" role="button">
                                    <?php esc_html_e('Learn more', 'wpdatatables'); ?>
                                </a>
                                <div class="clear"></div>
                            </div>
                        <?php } else { ?>
                            <div class="wdt-addons-links text-center">
                                <button class="wdt-plugin-installed btn btn-icon-text btn-primary">
                                    <i class="wpdt-icon-check-full"></i>
                                    <?php esc_html_e('Installed', 'wpdatatables'); ?>
                                </button>
                                <div class="clear"></div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <div class="col-1-4 p-l-0 col-md-6 col-xs-12">
                <div class="card wdt-addons-card">
                    <div class="thumbnail">
                        <div class="wpdt-addons-desc text-center">
                            <img class="img-responsive wdt-formidable-img"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/addons/formidable-forms-logo.png"
                                 alt="">
                        </div>
                        <h4 class="text-center">
                            <?php esc_html_e('Formidable Forms integration for wpDataTables', 'wpdatatables'); ?>
                        </h4>
                        <div class="caption p-0">
                            <p class="text-center">
                                <?php esc_html_e('Tool that adds "Formidable Form" as a new table type and allows you to create wpDataTables from Formidable Forms entries data.', 'wpdatatables'); ?>
                            </p>
                        </div>
                        <?php if (!defined('WDT_FF_ROOT_PATH')) { ?>
                            <div class="wdt-addons-links text-center">
                                <button id="wdt-formidable-integration"
                                        class="btn btn-icon-text btn-primary wdt-checkout-button"
                                        onclick=" window.open('https://wpdatatables.com/addons/?utm_source=wpdt-premium&amp;utm_medium=addons&amp;utm_content=wpdt&amp;utm_campaign=wpdt','_blank')">
                                    <i class="wpdt-icon-shopping-bag"></i>
                                    <?php esc_html_e('Purchase', 'wpdatatables'); ?>
                                </button>
                                <a href="https://wpdatatables.com/documentation/addons/formidable-forms-integration/?utm_source=wpdt-admin&amp;utm_medium=addons&amp;utm_campaign=wpdt&amp;utm_content=wpdt"
                                   target="_blank" rel="nofollow" class="wdt-addons-find-out-more" role="button">
                                    <?php esc_html_e('Learn more', 'wpdatatables'); ?>
                                </a>
                                <div class="clear"></div>
                            </div>
                        <?php } else { ?>
                            <div class="wdt-addons-links text-center">
                                <button class="wdt-plugin-installed btn btn-icon-text btn-primary">
                                    <i class="wpdt-icon-check-full"></i>
                                    <?php esc_html_e('Installed', 'wpdatatables'); ?>
                                </button>
                                <div class="clear"></div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <div class="col-1-4 p-l-0 col-md-6 col-xs-12">
                <div class="card wdt-addons-card">
                    <div class="thumbnail">
                        <div class="wpdt-addons-desc text-center">
                            <img class="img-responsive wdt-gravity-img"
                                 src="<?php echo WDT_ASSETS_PATH; ?>img/addons/gravity-forms-logo.png" alt="">
                        </div>
                        <h4 class="text-center">
                            <?php esc_html_e('Gravity Forms integration for wpDataTables', 'wpdatatables'); ?>
                        </h4>
                        <div class="caption p-0">
                            <p class="text-center">
                                <?php esc_html_e('Tool that adds "Gravity Form" as a new table type and allows you to create wpDataTables from Gravity Forms entries data.', 'wpdatatables'); ?>
                            </p>
                        </div>
                        <?php if (!defined('WDT_GF_ROOT_PATH')) { ?>
                            <div class="wdt-addons-links text-center">
                                <button id="wdt-gravity-integration"
                                        class="btn btn-icon-text btn-primary wdt-checkout-button"
                                        onclick=" window.open('https://wpdatatables.com/addons/?utm_source=wpdt-premium&amp;utm_medium=addons&amp;utm_content=wpdt&amp;utm_campaign=wpdt','_blank')">
                                    <i class="wpdt-icon-shopping-bag"></i>
                                    <?php esc_html_e('Purchase', 'wpdatatables'); ?>
                                </button>
                                <a href="https://wpdatatables.com/documentation/addons/gravity-forms-integration/?utm_source=wpdt-admin&amp;utm_medium=addons&amp;utm_campaign=wpdt&amp;utm_content=wpdt"
                                   target="_blank" rel="nofollow" class="wdt-addons-find-out-more" role="button">
                                    <?php esc_html_e('Learn more', 'wpdatatables'); ?>
                                </a>
                                <div class="clear"></div>
                            </div>
                        <?php } else { ?>
                            <div class="wdt-addons-links text-center">
                                <button class="wdt-plugin-installed btn btn-icon-text btn-primary">
                                    <i class="wpdt-icon-check-full"></i>
                                    <?php esc_html_e('Installed', 'wpdatatables'); ?>
                                </button>
                                <div class="clear"></div>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
        <?php if (!$wdtDashboardRefresh) : ?>
        <div class="row">
            <h4 class="wdt-row-title m-b-20 text-center">
                <?php esc_html_e('Need a booking plugin?', 'wpdatatables'); ?></h4>
        </div>
        <?php endif; ?>
        <div class="row wdt-amelia-section">
            <div class="col-sm-12 p-l-0 p-r-0">
                <div class="card wdt-amelia-card m-b-0">
                    <?php if ($wdtDashboardRefresh) : ?>
                    <div class="card-header"><h4 class="wdt-card-header-title"><?php esc_html_e('Need a booking plugin?', 'wpdatatables'); ?></h4></div>
                    <?php endif; ?>
                    <div class="card-body card-padding">
                        <?php if ($wdtDashboardRefresh) : ?><div class="wdt-amelia-art" aria-hidden="true"><span class="wdt-booking-calendar"><b>Amelia</b><span>✓ &nbsp; ✓ &nbsp; ✓<br>✓ &nbsp; ◇ &nbsp; ✓<br>◇ &nbsp; ✓ &nbsp; ◇</span></span><span class="wdt-tabella-character"></span></div><?php endif; ?>
                        <div class="col-sm-6 pull-left amelia-desc">
                            <img src="<?php echo WDT_ASSETS_PATH; ?>img/amelia-logo.png" alt="Amelia" style="width: 122px;">
                            <div class="amelia-title m-b-4">
                                <?php esc_html_e('Appointments and Events WordPress Booking Plugin', 'wpdatatables'); ?>
                            </div>
                            <p class="wpdt-text wpdt-font m-b-0">
                                <?php echo sprintf(esc_html__('Amelia is a simple yet powerful automated booking specialist, working 24/7 to make sure your customers can book appointments or events and pay online even while you sleep! %s businesses from healthcare, beauty, sports, automotive, educational, creative, HR and other industries use Amelia to flawlessly manage %s appointments and events worldwide each month.', 'wpdatatables'), AMELIA_NUMBER_OF_ACTIVE_INSTALLS, AMELIA_NUMBER_OF_APPOINTMENTS); ?></p>
                            <p>
                                <span class="wdt-stars-container stars-100">★★★★★</span>
                                <span class="wdt-rating"> <?php esc_html_e('Rating: 4.8 - ‎123 reviews') ?></span>

                            </p>
                            <a href="https://wpamelia.com/?utm_source=full&utm_medium=plugin&utm_campaign=wpdtful"
                               target="_blank" class="btn btn-primary">
                                <?php esc_html_e('Learn More', 'wpdatatables'); ?>
                                <i class="wpdt-icon-arrow-right"></i>
                            </a>

                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row wdt-dashboard-footer">
            <h6 class="text-center wdt-footer-title">
                <?php esc_html_e('Made by Melograno Venture Studio', 'wpdatatables'); ?>
                <a href="<?php echo WDT_COMPANY_URL; ?>/?utm_source=full&utm_medium=plugin&utm_campaign=wpdtful"
                   target="_blank">
                    <img src="<?php echo WDT_ASSETS_PATH; ?>img/Melograno-primary.svg" alt="" style="width: 28px">
                </a>
            </h6>
            <ul class="wpdt-footer-links text-center">
                <li><a href="https://wpdatatables.com/?utm_source=full&utm_medium=plugin&utm_campaign=wpdtful"
                       target="_blank">wpDataTables.com</a></li>
                <li>|</li>
                <li><a href="https://wpdatatables.com/documentation/general/features-overview/" rel="nofollow"
                       target="_blank"> <?php esc_html_e('Documentation', 'wpdatatables'); ?></a>
                </li>
                <li>|</li>
                <li><a href="<?php echo admin_url('admin.php?page=wpdatatables-support'); ?>">
                        <?php esc_html_e('Support Center', 'wpdatatables'); ?></a></li>
            </ul>
        </div>
    </div>
    <!-- /.container -->

</div>
<!-- /.wdt-datatables-admin-wrap .wrap -->


