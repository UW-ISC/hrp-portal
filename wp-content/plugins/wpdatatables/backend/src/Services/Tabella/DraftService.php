<?php
namespace WPDataTables\Services\Tabella;

use WP_Error;
use WPDataTables\Services\DataSource\TableConstructorService;

defined('ABSPATH') or die('Access denied.');

/** One bounded, user/site-scoped working draft. No table exists until explicit apply. */
final class DraftService
{
    const MAX_CONTEXTS = 20;
    const MAX_DRAFT_BYTES = 1048576;
    const MAX_USER_BYTES = self::MAX_CONTEXTS * self::MAX_DRAFT_BYTES;
    private static $context = '';
    private static $contextAllowed = true;
    /** Invalid resource headers must never fall back to another conversation. */
    public static function setContext(string $context): bool {
        self::$contextAllowed = false;
        self::$context = '';
        if ($context === '' || $context === 'shared') return self::$contextAllowed = true;
        if (!preg_match('/^(table|chart)-(new|[1-9][0-9]{0,9})$/D', $context, $match)) return false;
        if ($match[2] !== 'new') {
            global $wpdb;
            $id = (int) $match[2];
            $table = $wpdb->prefix . ($match[1] === 'table' ? 'wpdatatables' : 'wpdatacharts');
            if (!(int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d", $id))) return false;
            if (!current_user_can('manage_options')) {
                $permissions = Edition::permissions();
                if (!($match[1] === 'table' ? $permissions->canEditTable($id) : $permissions->canEditChart($id))) return false;
            }
        }
        self::$context = $context;
        return self::$contextAllowed = true;
    }
    private static function prefix(): string { return 'wdt_tabella_draft_' . get_current_blog_id(); }
    private static function validKey(string $key): bool {
        return (bool) preg_match('/^' . preg_quote(self::prefix(), '/') . '(?:_(?:table|chart)-(?:new|[1-9][0-9]{0,9}))?$/D', $key);
    }
    private static function activeLease(string $key, int $user): bool {
        global $wpdb;
        $lease = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $key . '_lock_' . $user));
        return $lease && (int) explode(':', (string) $lease)[0] >= time() - 180;
    }
    /** A bounded cursor scans abandoned users too; no draft payload is loaded by this query. */
    public static function cleanup(): void {
        global $wpdb;
        $key = 'wdt_tabella_draft_cleanup_lock';
        $old = get_option($key);
        if ($old && (int) explode(':', (string) $old)[0] < time() - 180) {
            $wpdb->delete($wpdb->options, ['option_name'=>$key, 'option_value'=>(string)$old]);
            wp_cache_delete($key, 'options');
        }
        $lease = time() . ':' . wp_generate_uuid4();
        if (!add_option($key, $lease, '', false)) return;
        try { self::cleanupBatch(); } finally {
            $wpdb->delete($wpdb->options, ['option_name'=>$key, 'option_value'=>$lease]);
            wp_cache_delete($key, 'options');
        }
    }
    private static function cleanupBatch(): void {
        global $wpdb;
        $cursor = (int) get_option('wdt_tabella_draft_cleanup_cursor', 0);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT umeta_id,user_id,meta_key FROM {$wpdb->usermeta} WHERE umeta_id>%d AND (meta_key=%s OR meta_key LIKE %s) ORDER BY umeta_id LIMIT 100", $cursor, self::prefix(), $wpdb->esc_like(self::prefix() . '_') . '%'), ARRAY_A);
        foreach ($rows as $row) {
            if (self::validKey($row['meta_key'])) self::expire($row['meta_key'], (int) $row['user_id']);
            $cursor = (int) $row['umeta_id'];
        }
        update_option('wdt_tabella_draft_cleanup_cursor', count($rows) === 100 ? $cursor : 0, false);
        if (count($rows) === 100 && !wp_next_scheduled('wdt_tabella_draft_cleanup_batch')) {
            wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, 'wdt_tabella_draft_cleanup_batch');
        }
    }
    private static function expire(string $key, int $user): void {
        $draft = get_user_meta($user, $key, true);
        if (!is_array($draft)) return;
        $recovery = in_array($draft['state'] ?? '', ['applying', 'needs_review'], true);
        $ttl = ($recovery ? 30 : 7) * DAY_IN_SECONDS;
        if ((int) ($draft['updated'] ?? 0) < time() - $ttl && !self::activeLease($key, $user)) {
            // Compare-and-delete protects a concurrently refreshed draft.
            delete_user_meta($user, $key, wp_slash($draft));
        }
    }
    public static function context(): string { return self::$context ?: 'shared'; }
    private static function key(): string { return 'wdt_tabella_draft_' . get_current_blog_id() . (self::$context ? '_'.self::$context : ''); }
    public static function get(): array {
        if (!self::$contextAllowed) return [];
        self::expire(self::key(), get_current_user_id());
        wp_cache_delete(get_current_user_id(), 'user_meta');
        $draft = get_user_meta(get_current_user_id(), self::key(), true);
        if (!is_array($draft)) return [];
        if (isset($draft['accessScope']) && !hash_equals($draft['accessScope'], Access::scopeHash())) {
            if (in_array($draft['state'] ?? '', ['applying','needs_review'], true)) {
                $previous = $draft;
                $draft = ['state'=>$draft['state'], 'updated'=>$draft['updated'] ?? time(), 'revision'=>wp_generate_uuid4(), 'accessScope'=>Access::scopeHash()];
                update_user_meta(get_current_user_id(), self::key(), wp_slash($draft), $previous);
            } else { delete_user_meta(get_current_user_id(), self::key(), wp_slash($draft)); return []; }
        }
        if (($draft['state'] ?? '') === 'applying' && ($draft['updated'] ?? 0) < time() - 180) {
            global $wpdb;
            $lease = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::key().'_lock_'.get_current_user_id()));
            if (!$lease || (int)explode(':', $lease)[0] < time() - 180) {
                $previous = $draft; $draft['state'] = 'needs_review'; PlanService::sync($draft); update_user_meta(get_current_user_id(), self::key(), wp_slash($draft), $previous);
            }
        }
        if (!empty($draft['research']) && (!Edition::supports('public_research') || !PublicResearchService::matches($draft['research'],$draft['chart']['table']??$draft['table']??null))) unset($draft['research']);
        return $draft;
    }
    public static function supported(): bool {
        return (self::manualSupported() || Edition::supports('simple_tables')) && Edition::permissions()->canCreateTables();
    }
    public static function manualSupported(): bool {
        return Edition::supports('manual_tables') && class_exists(TableConstructorService::class) && has_action('wp_ajax_wpdatatables_create_manual_table');
    }
    public static function validate($data) {
        if (is_array($data) && in_array($data['kind']??'',['wp_posts','wp_posts_count'],true) && !Edition::supports('posts_tables')) return self::unavailable();
        if (is_array($data) && ($data['kind']??'')==='wp_posts') return PostsTableService::prepare($data);
        if (is_array($data) && ($data['kind']??'')==='wp_posts_count') return new WP_Error('tabella_posts', __('A count of posts is prepared together with its chart. Ask for the chart you want, for example posts per category as a column chart.', 'wpdatatables'), ['status'=>400]);
        if (!is_array($data) || !isset($data['title'], $data['columns'], $data['rows']) || !is_string($data['title']) || !is_array($data['columns']) || !is_array($data['rows']) || count($data['columns']) < 1 || count($data['columns']) > 12 || count($data['rows']) > 20) return self::invalid();
        if (($data['kind']??'')==='simple' ? !Edition::supports('simple_tables') : !self::manualSupported()) return self::unavailable();
        $clean = ['title'=>sanitize_text_field($data['title']), 'columns'=>[], 'rows'=>[]];
        if(($data['kind']??'')==='simple'){$clean['kind']='simple';$clean['colors']=SimpleTableService::colors(is_array($data['colors']??null)?$data['colors']:[]);}
        if (!$clean['title'] || strlen($clean['title']) > 200) return self::invalid();
        foreach ($data['columns'] as $column) {
            if (!is_array($column) || !isset($column['name'], $column['type']) || !is_string($column['name']) || !in_array($column['type'], ['string','int','float'], true)) return self::invalid();
            $name = sanitize_text_field($column['name']);
            /* translators: %d: column number */
            if (!$name || strlen($name) > 100 || in_array($name, array_column($clean['columns'], 'name'), true)) return self::invalidAt(sprintf(__('Column %d needs its own name of up to 100 characters.', 'wpdatatables'), count($clean['columns']) + 1));
            $clean['columns'][] = ['name'=>$name, 'type'=>$column['type']];
        }
        foreach (array_values($data['rows']) as $r => $row) {
            if (!is_array($row) || count($row) !== count($clean['columns'])) return self::invalid();
            $values = [];
            foreach (array_values($row) as $i=>$cell) {
                if (!is_scalar($cell) || is_bool($cell)) return self::invalid();
                // Names the cell, so a direct edit of the sample shows which value to correct.
                $where = [$clean['columns'][$i]['name'], $r + 1];
                /* translators: 1: column name, 2: row number */
                if (strlen((string)$cell) > 250) return self::invalidAt(vsprintf(__('"%1$s" in row %2$d is longer than 250 characters.', 'wpdatatables'), $where));
                $value = sanitize_text_field((string)$cell);
                $type = $clean['columns'][$i]['type'];
                /* translators: 1: column name, 2: row number */
                if ($type === 'int' && (!preg_match('/^-?\d+$/D', $value) || abs((float)$value) > 2147483647)) return self::invalidAt(vsprintf(__('"%1$s" in row %2$d must be a whole number.', 'wpdatatables'), $where));
                /* translators: 1: column name, 2: row number */
                if ($type === 'float' && (!preg_match('/^-?\d+(\.\d{1,2})?$/D', $value) || abs((float)$value) > 99999999.99)) return self::invalidAt(vsprintf(__('"%1$s" in row %2$d must be a number with up to 2 decimal places, written with a decimal point.', 'wpdatatables'), $where));
                // The existing CSV importer interprets formulas: reject formula-like text, but keep plain negative numbers.
                /* translators: 1: column name, 2: row number */
                if ($type === 'string' && preg_match('/^[=+@\-]/', ltrim($value)) && !preg_match('/^-\d+(\.\d+)?$/D', $value)) return self::invalidAt(vsprintf(__('"%1$s" in row %2$d cannot start with =, +, - or @.', 'wpdatatables'), $where));
                $values[] = $value;
            }
            $clean['rows'][] = $values;
        }
        return $clean;
    }
    public static function save(array $draft): void {
        if (!self::$contextAllowed || !get_current_user_id()) throw new \RuntimeException('Invalid draft context');
        if (!$draft) { delete_user_meta(get_current_user_id(), self::key()); return; }
        if (!isset($draft['updated'])) $draft['updated'] = time();
        $bytes = strlen(serialize($draft));
        if ($bytes > self::MAX_DRAFT_BYTES) {
            if (!in_array($draft['state'] ?? '', ['applying','needs_review','created','source_created','chart_created','edit_applied','bulk_applied'], true)) throw new \LengthException('Draft storage limit exceeded');
            // Retain the completion/recovery fence even if an operation's response grew.
            $draft = array_intersect_key($draft, array_flip(['state','updated','revision','accessScope','tableId','chartId','editorUrl']));
            if ($draft['state'] === 'applying') $draft['state'] = 'needs_review';
            $bytes = strlen(serialize($draft));
        }
        if (metadata_exists('user', get_current_user_id(), self::key())) {
            self::write($draft);
            return;
        }
        global $wpdb;
        // Serialize quota checks across this user's contexts; never wait on a PHP worker.
        $quotaKey = self::prefix() . '_quota_' . get_current_user_id();
        $quota = time() . ':' . wp_generate_uuid4();
        $old = get_option($quotaKey);
        if ($old && (int) explode(':', (string) $old)[0] < time() - 180) {
            $wpdb->delete($wpdb->options, ['option_name'=>$quotaKey, 'option_value'=>(string)$old]);
            wp_cache_delete($quotaKey, 'options');
        }
        if (!add_option($quotaKey, $quota, '', false)) throw new \RuntimeException('Draft storage busy');
        try {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT meta_key,LENGTH(meta_value) AS bytes FROM {$wpdb->usermeta} WHERE user_id=%d AND (meta_key=%s OR meta_key LIKE %s) LIMIT 101", get_current_user_id(), self::prefix(), $wpdb->esc_like(self::prefix() . '_') . '%'), ARRAY_A);
            $count = 0; $total = $bytes;
            $existing = metadata_exists('user', get_current_user_id(), self::key());
            foreach ($rows as $row) {
                if (!self::validKey($row['meta_key']) || $row['meta_key'] === self::key()) continue;
                self::expire($row['meta_key'], get_current_user_id());
                if (!metadata_exists('user', get_current_user_id(), $row['meta_key'])) continue;
                ++$count; $total += (int) $row['bytes'];
            }
            if (!$existing && ($count >= self::MAX_CONTEXTS || $total > self::MAX_USER_BYTES)) throw new \LengthException('Draft storage limit exceeded');
            self::write($draft);
        } finally {
            $wpdb->delete($wpdb->options, ['option_name'=>$quotaKey, 'option_value'=>$quota]);
            wp_cache_delete($quotaKey, 'options');
        }
    }
    /** update_user_meta() also returns false for an unchanged value, so a failed write is told apart by reading back. */
    private static function write(array $draft): void {
        if (update_user_meta(get_current_user_id(), self::key(), wp_slash($draft)) !== false) return;
        if (maybe_serialize(get_user_meta(get_current_user_id(), self::key(), true)) !== maybe_serialize($draft)) throw new \RuntimeException('Draft storage failed');
    }
    private static $lease = '';
    /** Every value this request held: a rolled-back transaction restores an earlier one. */
    private static $leases = [];
    public static function lock(): bool {
        if (!self::$contextAllowed || !get_current_user_id()) return false;
        global $wpdb;
        $key = self::key().'_lock_'.get_current_user_id();
        $old = get_option($key);
        if ($old && (int) explode(':', (string)$old)[0] < time() - 180) {
            // Compare-and-delete: never remove a replacement lease owned by another request.
            $wpdb->delete($wpdb->options, ['option_name'=>$key, 'option_value'=>(string)$old]); wp_cache_delete($key, 'options');
        }
        $lease = time().':'.wp_generate_uuid4();
        if (!add_option($key, $lease, '', false)) return false;
        self::$lease = $lease; self::$leases = [$lease]; return true;
    }
    public static function ownsLock(): bool {
        if (self::$lease === '') return false;
        global $wpdb;
        // Atomically renew the owned lease before persistence; never trust request-local option cache.
        $key = self::key().'_lock_'.get_current_user_id(); $renewed = time().':'.wp_generate_uuid4();
        $changed = $wpdb->update($wpdb->options, ['option_value'=>$renewed], ['option_name'=>$key,'option_value'=>self::$lease]);
        wp_cache_delete($key, 'options');
        if ($changed !== 1) return false;
        self::$lease = $renewed; self::$leases[] = $renewed; return true;
    }
    public static function unlock(): void {
        global $wpdb;
        $key = self::key().'_lock_'.get_current_user_id();
        foreach (array_unique(array_merge(self::$leases, [self::$lease])) as $lease) if ($lease !== '') $wpdb->delete($wpdb->options, ['option_name'=>$key, 'option_value'=>$lease]);
        wp_cache_delete($key, 'options'); self::$lease = ''; self::$leases = [];
    }
    public static function conflict() { return new WP_Error('tabella_revision', __('Your draft changed in another window. Reload to review the latest version.', 'wpdatatables'), ['status'=>409]); }
    private static function unavailable() { return new WP_Error('tabella_edition', __('This kind of table cannot be created with Tabella AI in this edition. Nothing was changed.', 'wpdatatables'), ['status'=>400]); }
    private static function invalid() { return new WP_Error('tabella_draft', __('Use a title, 1–12 text or numeric columns and up to 20 short rows. Please revise the sample.', 'wpdatatables'), ['status'=>400]); }
    private static function invalidAt(string $message) { return new WP_Error('tabella_draft', $message, ['status'=>400]); }
    public static function reset($revision) {
        $old = self::get();
        if (!self::lock()) return self::conflict();
        try {
            $old = self::get();
            if (($old['revision'] ?? '') !== $revision || ($old['state'] ?? '') === 'applying') return self::conflict();
            self::save([]); return ['draft'=>[]];
        } finally { self::unlock(); }
    }
    /** Internal native-constructor adapter. Caller must hold the draft lock and check permissions. */
    public static function createReviewedTable(array $table, string $description = ''): int {
        if (!Access::canUse() || !self::supported() || !self::ownsLock()) throw new \RuntimeException('Creation unavailable');
        $validated = self::validate($table);
        if (is_wp_error($validated)) throw new \RuntimeException('Invalid review');
        $table = $validated; $file = '';
        if(($table['kind']??'')==='simple')return SimpleTableService::create($table);
        if(($table['kind']??'')==='wp_posts')return PostsTableService::create($table);
        if (!self::manualSupported()) throw new \RuntimeException('Creation unavailable');
        try {
            $data = ['name'=>$table['title'], 'table_description'=>sanitize_textarea_field($description), 'connection'=>'', 'name_in_database'=>'', 'is_used_prefix_for_db_name'=>1, 'columns'=>[]];
            foreach ($table['columns'] as $column) $data['columns'][] = $column + ['orig_header'=>$column['name'], 'possible_values'=>'', 'default_value'=>'', 'dateInputFormat'=>'Y-m-d', 'predefined_type_in_db'=>['string'=>'VARCHAR','int'=>'INT','float'=>'DECIMAL'][$column['type']], 'predefined_type_value_in_db'=>'255'];
            $service = Edition::service(TableConstructorService::class);
            $data = apply_filters('wpdatatables_before_create_manual_table', $data);
            if ($table['rows']) {
                // Local temporary CSV is consumed by the established importer; never publicly uploaded.
                require_once ABSPATH . 'wp-admin/includes/file.php';
                $file = wp_tempnam('tabella.csv');
                if (!$file) throw new \RuntimeException('Temporary file unavailable');
                $csv = $file . '.csv'; if (!rename($file, $csv)) throw new \RuntimeException('Temporary file unavailable'); $file = $csv;
                $stream = fopen($file, 'w'); if (!$stream) throw new \RuntimeException('Temporary file unavailable');
                fputcsv($stream, array_column($table['columns'], 'name'));
                foreach ($table['rows'] as $row) {
                    // The existing importer interprets CSV decimals using the site's number format.
                    if ((get_option('wdtNumberFormat') ?: 1) == 1) foreach ($row as $i=>$value) if ($table['columns'][$i]['type'] === 'float') $row[$i] = str_replace('.', ',', $value);
                    fputcsv($stream, $row);
                }
                fclose($stream);
                $data['file'] = $file;
                $result = $service->importFromFile($data); $id = $result['tableId'];
            } else {
                $id = $service->createManualTable($data);
                if (!is_numeric($id)) throw new \RuntimeException('Creation failed');
            }
            return (int)$id;
        } finally { if ($file && file_exists($file)) unlink($file); }
    }
    public static function apply($revision) {
        if (!Access::canUse() || !self::supported()) return new WP_Error('tabella_edition', __('Manual table creation is not available for this account or edition.', 'wpdatatables'), ['status'=>403]);
        if (!self::lock()) return self::conflict();
        $file = '';
        try {
            $draft = self::get();
            if (($draft['revision'] ?? '') !== $revision) return self::conflict();
            if (($draft['state'] ?? '') === 'created') return ['draft'=>PlanService::publicDraft($draft)];
            if (($draft['state'] ?? '') !== 'preview') return self::conflict();
            $table = self::validate($draft['table'] ?? null);
            if (is_wp_error($table)) return $table;
            $draft['state'] = 'applying'; $draft['updated'] = time(); PlanService::sync($draft);self::save($draft);
            $id = self::createReviewedTable($table, Edition::supports('public_research') ? PublicResearchService::description($draft['research']??[]) : '');
            PlanService::complete($draft,'create_table',['kind'=>'table','id'=>(int)$id],$revision);
            $draft['state'] = 'created'; $draft['tableId'] = (int)$id;
            $draft['editorUrl'] = admin_url('admin.php?page=wpdatatables-constructor&source'.(($table['kind']??'')==='simple'?'&simple':'').'&table_id='.(int)$id);
            if (!self::ownsLock()) return self::conflict();
            PlanService::sync($draft);self::save($draft); return ['draft'=>PlanService::publicDraft($draft)];
        } catch (\Throwable $error) {
            // A legacy operation may have partially written. Never retry automatically or claim rollback.
            $draft['state'] = 'needs_review'; if (self::ownsLock()) { try { PlanService::sync($draft);self::save($draft); } catch (\Throwable $ignored) {} }
            return new WP_Error('tabella_create_failed', __('Creation did not finish cleanly. Check Browse Tables before trying again; a partial table may exist.', 'wpdatatables'), ['status'=>500]);
        } finally { if ($file && file_exists($file)) unlink($file); self::unlock(); }
    }
}
