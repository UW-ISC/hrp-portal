<?php defined('ABSPATH') or die('Access denied.');
// Presentation-only opt-in. Existing controllers, forms and extension hooks remain authoritative.
$wdtBrowseRefresh = isset($_GET['wdt_ui']) && is_string($_GET['wdt_ui']) && $_GET['wdt_ui'] === 'preview';
$wdtBrowseFolderOptions = json_decode((string) get_option('wdtFolderOptions', '{}'), true);
$wdtBrowseFoldersCollapsed = !empty($wdtBrowseFolderOptions['table']['collapsed']);
$wdtBrowseUrl = admin_url('admin.php?page=wpdatatables-administration');
?>

<!-- .wdt-datatables-admin-wrap -->
<div class="wrap wdt-datatables-admin-wrap<?php echo $wdtBrowseRefresh ? ' wdt-browse-refresh' . ($wdtBrowseFoldersCollapsed ? ' wdt-folders-start-collapsed' : '') : ''; ?>" data-search-label="<?php esc_attr_e('Search tables by name, description or ID', 'wpdatatables'); ?>" data-no-results="<?php esc_attr_e('No tables match your search. Try another name or ID.', 'wpdatatables'); ?>" data-expand-folders="<?php esc_attr_e('Expand folders', 'wpdatatables'); ?>" data-collapse-folders="<?php esc_attr_e('Collapse folders', 'wpdatatables'); ?>" data-selected-one="<?php esc_attr_e('%d selected item', 'wpdatatables'); ?>" data-selected-many="<?php esc_attr_e('%d selected items', 'wpdatatables'); ?>" data-select-to-move="<?php esc_attr_e('Select items to move', 'wpdatatables'); ?>" data-selected-item="<?php esc_attr_e('Selected item', 'wpdatatables'); ?>">

    <?php if ($wdtBrowseRefresh) : ?>
        <header class="wdt-browse-heading">
            <div class="wdt-browse-brand"><img src="<?php echo esc_url(WDT_ROOT_URL . 'assets/img/logo.svg'); ?>" alt="wpDataTables" />
                
            </div>
            <div class="wdt-header-tools"><button type="button" class="wdt-theme-toggle" data-light-label="<?php esc_attr_e('Light mode', 'wpdatatables'); ?>" data-dark-label="<?php esc_attr_e('Dark mode', 'wpdatatables'); ?>" aria-label="<?php esc_attr_e('Dark mode', 'wpdatatables'); ?>"><span aria-hidden="true">◐</span> <span class="wdt-theme-label"><?php esc_html_e('Dark mode', 'wpdatatables'); ?></span></button>
            <a class="wdt-classic-link" href="<?php echo esc_url(add_query_arg('wdt_ui', 'classic', $wdtBrowseUrl)); ?>"><?php esc_html_e('Switch to classic', 'wpdatatables'); ?> <span aria-hidden="true">↗</span></a></div>
        </header>
        <section class="wdt-browse-intro" aria-labelledby="wdt-browse-title">
            <div>
                <h1 id="wdt-browse-title"><?php esc_html_e('Tables', 'wpdatatables'); ?></h1>
            </div>
            <div class="wdt-create-actions"><button type="button" class="wdt-tabella-toggle" aria-haspopup="dialog" aria-controls="wdt-tabella-chat"><span class="wdt-tabella-character" aria-hidden="true"></span><?php esc_html_e('Ask Tabella AI', 'wpdatatables'); ?></button>
            <a class="btn btn-primary wdt-create-table" href="<?php echo esc_url(admin_url('admin.php?page=wpdatatables-constructor')); ?>"><i class="wpdt-icon-plus" aria-hidden="true"></i> <?php esc_html_e('Create a table', 'wpdatatables'); ?></a></div>
        </section>
        <div class="wdt-browse-notices"></div>
        <dialog id="wdt-tabella-chat" class="wdt-tabella-chat" aria-labelledby="wdt-tabella-title">
            <header><div><h2 id="wdt-tabella-title"><?php esc_html_e('Tabella AI', 'wpdatatables'); ?></h2></div><button type="button" class="wdt-tabella-close" aria-label="<?php esc_attr_e('Close Tabella AI', 'wpdatatables'); ?>">×</button></header>
            <?php include WDT_TEMPLATE_PATH . 'admin/tabella/setup.inc.php'; ?>
            <footer><button type="button" class="wdt-tabella-return"><?php esc_html_e('Back to my tables', 'wpdatatables'); ?> →</button></footer>
        </dialog>
        <?php do_action('wpdatatables_add_browse_table_notice_info'); ?>
    <?php else : ?>
        <a class="wdt-try-refresh" href="<?php echo esc_url(add_query_arg('wdt_ui', 'preview', $wdtBrowseUrl)); ?>"><?php esc_html_e('Try the new design', 'wpdatatables'); ?> →</a>
        <?php do_action('wpdatatables_add_browse_table_notice_info'); ?>
    <?php endif; ?>

    <!-- .container -->
    <div class="container">

        <!-- .row -->
        <div class="row" style="display: flex">

            <?php do_action('wpdatatables_add_browse_table_card'); ?>

            <!-- .card .wdt-browse-table -->
            <div class="card wdt-browse-table">

                <!-- Preloader -->
                <?php include WDT_TEMPLATE_PATH . 'admin/common/preloader.inc.php'; ?>
                <!-- /Preloader -->

                <!-- .card-header -->
                <div class="card-header wdt-admin-card-header ch-alt">
                    <img id="wpdt-inline-logo"
                         src="<?php echo WDT_ROOT_URL; ?>assets/img/logo.svg"/>
                    <h2>
                        <span style="display: none">wpDataTables</span>
                        <?php esc_html_e('Browse Tables', 'wpdatatables'); ?>
                    </h2>
                    <ul class="actions">
                        <li>
                            <button onclick="location.href='admin.php?page=wpdatatables-constructor'"
                                    class="btn btn-primary wdt-add-new">
                                <i class="wpdt-icon-plus"></i>
                                <?php esc_html_e('Add New', 'wpdatatables'); ?>
                            </button>
                        </li>
                    </ul>
                </div>
                <!--/ .card-header -->

                <form method="post" action="<?php echo esc_url($wdtBrowseRefresh ? add_query_arg('wdt_ui', 'preview', $wdtBrowseUrl) : $wdtBrowseUrl); ?>"
                      id="wdt-datatables-browse-table">
                    <?php if ($wdtBrowseRefresh) : ?><input type="hidden" name="wdt_ui" value="preview" /><?php endif; ?>
                    <?php echo $tableHTML; ?>
                    <?php wp_nonce_field('wdtDeleteTableNonce', 'wdtNonce'); ?>
                </form>
            </div>
            <!--/ .card .wdt-browse-table -->

        </div>
        <!--/ .row -->

    </div>
    <!-- .container -->

    <!-- Delete modal -->
    <?php include WDT_TEMPLATE_PATH . 'common/delete_modal.inc.php'; ?>
    <!-- /Delete modal -->

    <!-- Duplicate table modal -->
    <?php include WDT_TEMPLATE_PATH . 'admin/browse/table/duplicate_table_modal.inc.php'; ?>
    <!-- /Duplicate table modal -->

</div>
<!--/ .wdt-datatables-admin-wrap -->
