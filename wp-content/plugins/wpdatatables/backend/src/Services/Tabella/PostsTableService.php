<?php
namespace WPDataTables\Services\Tabella;

defined('ABSPATH') or die('Access denied.');

/** A bounded recipe over the existing WP Posts renderer and configuration facades. */
final class PostsTableService
{
    const PREVIEW_ROWS = 20;
    const MAX_POSTS = 2000;
    const MAX_FIELDS = 12;
    const MAX_FILTERS = 3;
    const MAX_FILTER_TERMS = 10;
    const MAX_GROUPS = 20;
    private const SKINS = ['prism','aurora','editorial'];
    private const FEATURED = 'wdt_featured_image';
    /** Column keys the native renderer always produces; a meta key may not shadow one. */
    private const NATIVE = ['ID','post_author','post_date','post_date_gmt','post_content','post_title','post_excerpt','post_status','post_category','tags_input','comment_status','ping_status','post_password','post_name','to_ping','pinged','post_modified','post_modified_gmt','post_content_filtered','post_parent','guid','menu_order','post_mime_type','comment_count','filter','ancestors','page_template'];
    private const ACF_TYPES = ['text'=>'string','textarea'=>'string','email'=>'string','url'=>'string','select'=>'string','radio'=>'string','button_group'=>'string','checkbox'=>'string','true_false'=>'string','date_picker'=>'string','date_time_picker'=>'string','time_picker'=>'string','number'=>'float','range'=>'float'];

    public static function supported(): bool {
        return Access::canUse() && DraftService::supported()
            && class_exists('WDTIntegration\\WPQueryIntegration')
            && has_action('wpdatatables_generate_wp_posts_query');
    }
    private static function fail(string $message, int $status = 400) {
        return new \WP_Error('tabella_posts', $message, ['status'=>$status]);
    }
    /** Publicly viewable types only: what the saved table shows is visible to every table viewer. */
    public static function types(): array {
        $types = [];
        foreach (get_post_types([], 'objects') as $type) {
            if ($type->name !== 'attachment' && is_post_type_viewable($type)) $types[$type->name] = $type;
        }
        return $types;
    }
    /** Field key => preview label, for one post type. */
    public static function fields(string $type): array {
        $fields = ['post_title'=>__('Title','wpdatatables'),'post_author'=>__('Author','wpdatatables'),'post_date'=>__('Published','wpdatatables'),'post_modified'=>__('Modified','wpdatatables'),'post_excerpt'=>__('Excerpt','wpdatatables'),'post_name'=>__('Slug','wpdatatables'),'post_status'=>__('Status','wpdatatables'),'comment_count'=>__('Comments','wpdatatables')];
        if (post_type_supports($type, 'thumbnail')) $fields['featured_image'] = __('Featured image','wpdatatables');
        foreach (self::taxonomies($type) as $name=>$taxonomy) $fields[self::taxonomyField($name)] = sanitize_text_field($taxonomy->labels->name);
        foreach (self::metaKeys($type) as $key=>$meta) $fields['meta:'.$key] = $meta['label'];
        return $fields;
    }
    /**
     * Custom fields that are meant to be public: registered for the REST API, or ACF fields of the type.
     * Protected keys and keys that only exist in the database are never offered.
     */
    public static function metaKeys(string $type): array {
        $keys = []; $reserved = array_merge(self::NATIVE, [self::FEATURED], array_keys(get_object_taxonomies($type, 'objects')));
        $usable = static function ($key) use ($reserved) { return is_string($key) && $key !== '' && strlen($key) <= 100 && !is_protected_meta($key, 'post') && !in_array($key, $reserved, true) && strpos($key, ':') === false; };
        foreach (array_merge(get_registered_meta_keys('post', ''), get_registered_meta_keys('post', $type)) as $key=>$args) {
            $kind = ['string'=>'string','integer'=>'int','number'=>'float','boolean'=>'string'][$args['type'] ?? ''] ?? null;
            if (empty($args['show_in_rest']) || !$kind || !$usable($key)) continue;
            $keys[$key] = ['label'=>sanitize_text_field(($args['description'] ?? '') ?: $key), 'type'=>$kind];
        }
        if (function_exists('acf_get_field_groups') && function_exists('acf_get_fields')) {
            foreach ((array) acf_get_field_groups(['post_type'=>$type]) as $group) {
                foreach ((array) acf_get_fields($group['key'] ?? $group) as $field) {
                    $key = $field['name'] ?? '';
                    if (!isset(self::ACF_TYPES[$field['type'] ?? '']) || !$usable($key)) continue;
                    $keys[$key] = ['label'=>sanitize_text_field(($field['label'] ?? '') ?: $key), 'type'=>self::ACF_TYPES[$field['type']]];
                }
            }
        }
        return array_slice($keys, 0, 30, true);
    }
    public static function numeric(string $postType, string $field): bool { return self::type($postType, $field) !== 'string'; }
    private static function type(string $postType, string $field): string {
        if ($field === 'comment_count') return 'int';
        return strpos($field, 'meta:') === 0 ? (self::metaKeys($postType)[substr($field, 5)]['type'] ?? 'string') : 'string';
    }
    /** Public taxonomies of a type; a private one never becomes a column or a filter. */
    public static function taxonomies(string $type): array {
        $taxonomies = [];
        foreach (get_object_taxonomies($type, 'objects') as $name=>$taxonomy) if (is_taxonomy_viewable($taxonomy)) $taxonomies[$name] = $taxonomy;
        return $taxonomies;
    }
    /** Category and tags keep their native columns; other taxonomies are custom field columns. */
    private static function taxonomyField(string $taxonomy): string {
        return ['category'=>'post_category','post_tag'=>'tags_input'][$taxonomy] ?? 'tax:'.$taxonomy;
    }
    private static function fieldTaxonomy(string $field): ?string {
        if ($field === 'post_category') return 'category';
        if ($field === 'tags_input') return 'post_tag';
        return strpos($field, 'tax:') === 0 ? substr($field, 4) : null;
    }
    /** Column key of a recipe field in the saved native table. */
    public static function header(string $field): string {
        if ($field === 'featured_image') return self::FEATURED;
        if (strpos($field, 'meta:') === 0) return substr($field, 5);
        return strpos($field, 'tax:') === 0 ? substr($field, 4) : $field;
    }
    private static function defaults(string $type): array {
        return array_values(array_intersect(['post_title','post_author','post_category','post_date'], array_keys(self::fields($type))));
    }
    /** Site structure offered to the model: names and labels, never post content. */
    public static function catalog(): array {
        $catalog = [];
        foreach (array_slice(self::types(), 0, 20, true) as $name=>$type) {
            $filters = [];
            foreach (array_slice(self::taxonomies($name), 0, 8, true) as $slug=>$taxonomy) {
                $terms = get_terms(['taxonomy'=>$slug,'hide_empty'=>true,'orderby'=>'count','order'=>'DESC','number'=>16,'fields'=>'names']);
                $terms = is_wp_error($terms) ? [] : array_values(array_map('sanitize_text_field', $terms));
                $filters[] = ['taxonomy'=>$slug, 'label'=>sanitize_text_field($taxonomy->labels->name), 'terms'=>array_slice($terms, 0, 15), 'moreTerms'=>count($terms) > 15];
            }
            $entry = ['postType'=>$name, 'label'=>sanitize_text_field($type->labels->name), 'fields'=>self::fields($name), 'filters'=>$filters];
            if (ChartCreationService::supported()) $entry += ['countBy'=>array_keys(self::groupings($name)), 'numericFields'=>array_values(array_filter(array_keys(self::fields($name)), static function ($field) use ($name) { return self::numeric($name, $field); }))];
            $catalog[] = $entry;
        }
        return $catalog;
    }
    /** What a count snapshot can be grouped by, key => label, for one post type. */
    public static function groupings(string $type): array {
        $groups = [];
        foreach (self::taxonomies($type) as $name=>$taxonomy) $groups[self::taxonomyField($name)] = sanitize_text_field($taxonomy->labels->name);
        return $groups + ['author'=>__('Author','wpdatatables'), 'month'=>__('Month','wpdatatables'), 'year'=>__('Year','wpdatatables')];
    }
    /**
     * Count matching published items per group, once. The result is an ordinary table draft plus
     * a description of how it was counted; nothing in it stays linked to the content.
     */
    public static function counts($input) {
        $recipe = self::validate(is_array($input) ? ['fields'=>['post_title']] + $input : $input);
        if (is_wp_error($recipe)) return $recipe;
        $type = self::types()[$recipe['postType']]; $groups = self::groupings($recipe['postType']); $by = $input['groupBy'] ?? '';
        if (!is_string($by) || !isset($groups[$by])) {
            /* translators: 1: content type label, 2: list of grouping keys */
            return self::fail(sprintf(__('%1$s can be counted by: %2$s.', 'wpdatatables'), $type->labels->name, implode(', ', array_keys($groups))));
        }
        $ids = (new \WP_Query(['fields'=>'ids','posts_per_page'=>self::MAX_POSTS + 1,'no_found_rows'=>true] + self::query($recipe, 0)))->posts;
        $limit = self::bounds($recipe, count($ids) > self::MAX_POSTS ? (int) (new \WP_Query(self::query($recipe, 1)))->found_posts : count($ids));
        if (is_wp_error($limit)) return $limit;
        global $wpdb; $counts = []; $list = implode(',', array_map('intval', $ids)); $taxonomy = self::fieldTaxonomy($by);
        if ($taxonomy !== null) {
            $with = [];
            foreach ((array) wp_get_object_terms($ids, $taxonomy, ['fields'=>'all_with_object_id']) as $term) { $counts[$term->name] = ($counts[$term->name] ?? 0) + 1; $with[$term->object_id] = true; }
            arsort($counts);
            /* translators: %s: taxonomy label */
            if (count($with) < count($ids)) $counts[sprintf(__('No %s', 'wpdatatables'), $groups[$by])] = count($ids) - count($with);
        } elseif ($by === 'author') {
            foreach ($wpdb->get_results("SELECT post_author AS k, COUNT(*) AS n FROM {$wpdb->posts} WHERE ID IN ($list) GROUP BY post_author ORDER BY n DESC") as $row) {
                $name = (string) get_the_author_meta('display_name', (int) $row->k);
                if ($name === '') $name = '#'.(int) $row->k;
                $counts[$name] = ($counts[$name] ?? 0) + (int) $row->n;
            }
        } else {
            $format = $by === 'month' ? '%Y-%m' : '%Y';
            foreach ($wpdb->get_results($wpdb->prepare("SELECT DATE_FORMAT(post_date, %s) AS k, COUNT(*) AS n FROM {$wpdb->posts} WHERE ID IN ($list) GROUP BY k ORDER BY k DESC", $format)) as $row) $counts[(string) $row->k] = (int) $row->n;
        }
        $groupsFound = count($counts); $counts = array_slice($counts, 0, self::MAX_GROUPS, true);
        if ($taxonomy === null && $by !== 'author') $counts = array_reverse($counts, true);
        $rows = [];
        foreach ($counts as $label=>$count) {
            // The table importer reads a leading = + @ - as a formula.
            $label = ltrim(sanitize_text_field((string) $label), "=+@- \t");
            $rows[] = [function_exists('mb_substr') ? mb_substr($label !== '' ? $label : '—', 0, 200) : substr($label !== '' ? $label : '—', 0, 200), (string) $count];
        }
        $typeLabel = sanitize_text_field($type->labels->name);
        $columns = [['name'=>$groups[$by], 'type'=>'string'], ['name'=>$typeLabel !== $groups[$by] ? $typeLabel : __('Count','wpdatatables'), 'type'=>'int']];
        return ['table'=>['title'=>$recipe['title'], 'columns'=>$columns, 'rows'=>$rows],
            'snapshot'=>['kind'=>'wp_posts_count','postType'=>$recipe['postType'],'typeLabel'=>$typeLabel,'groupBy'=>$by,'groupLabel'=>$groups[$by],'filter'=>$recipe['filter'],'total'=>count($ids),'groups'=>$groupsFound,'shown'=>count($rows),'repeats'=>$taxonomy !== null,'takenAt'=>time()]];
    }
    public static function snapshotDescription(array $snapshot): string {
        /* translators: 1: content type label, 2: grouping label, 3: date and time */
        return sprintf(__('Snapshot: published %1$s counted by %2$s on %3$s. It does not update when the content changes.', 'wpdatatables'), $snapshot['typeLabel'] ?? '', $snapshot['groupLabel'] ?? '', wp_date(get_option('date_format').' '.get_option('time_format'), (int) ($snapshot['takenAt'] ?? time())));
    }
    /** Empty and over-limit sources share one wording for live tables and count snapshots. */
    private static function bounds(array $recipe, int $total) {
        $type = self::types()[$recipe['postType']];
        if (!$total) {
            /* translators: %s: content type label */
            return self::fail($recipe['filter']
                ? sprintf(__('No published %1$s match the filter (%2$s), so there is nothing to show yet.', 'wpdatatables'), $type->labels->name, implode('; ', array_column($recipe['filter'], 'label')))
                : sprintf(__('No published %s without a password were found, so there is nothing to show yet.', 'wpdatatables'), $type->labels->name));
        }
        if ($total > self::MAX_POSTS) {
            $taxonomies = array_diff_key(self::taxonomies($recipe['postType']), array_flip(array_column($recipe['filter'], 'taxonomy')));
            $hint = $taxonomies
                /* translators: %s: list of taxonomy labels */
                ? sprintf(__('Narrow it with a filter by %s, or use the native WordPress Posts builder for a source this large.', 'wpdatatables'), implode(', ', array_map(static function ($taxonomy) { return $taxonomy->labels->name; }, $taxonomies)))
                : __('Use the native WordPress Posts builder for a source this large.', 'wpdatatables');
            /* translators: 1: number of matching posts, 2: content type label, 3: supported maximum, 4: what to do next */
            return self::fail(sprintf(__('%1$s published %2$s match, and Tabella prepares live content for up to %3$s items. %4$s', 'wpdatatables'), number_format_i18n($total), $type->labels->name, number_format_i18n(self::MAX_POSTS), $hint));
        }
        return true;
    }
    /** The model sees the recipe and its shape; preview rows stay in the browser. */
    public static function forModel(array $table): array {
        $table['previewRows'] = count($table['rows'] ?? []);
        $table['rowsWithheld'] = true;
        unset($table['rows']);
        return $table;
    }
    public static function validate($input) {
        if (!self::supported()) return self::fail(__('Live posts tables need the WordPress Posts integration and permission to create tables.', 'wpdatatables'), 403);
        if (!is_array($input) || !is_string($input['title'] ?? null) || !is_string($input['postType'] ?? 'post') || !is_string($input['skin'] ?? 'prism')) return self::fail(__('The live posts request was incomplete. Describe the posts table again.', 'wpdatatables'));
        $title = sanitize_text_field($input['title']);
        if (!$title || strlen($title) > 200) return self::fail(__('Use a table title of up to 200 characters.', 'wpdatatables'));
        $types = self::types(); $type = $input['postType'] ?? 'post';
        if (!isset($types[$type])) {
            /* translators: 1: requested post type, 2: list of available post types */
            return self::fail(sprintf(__('The content type “%1$s” is not available for a live posts table. Available types: %2$s.', 'wpdatatables'), sanitize_text_field($type), implode(', ', array_keys($types))));
        }
        $skin = $input['skin'] ?? 'prism';
        if (!in_array($skin, self::SKINS, true)) $skin = 'prism';
        $available = self::fields($type);
        $fields = $input['fields'] ?? self::defaults($type);
        if (!is_array($fields) || !$fields || count($fields) > self::MAX_FIELDS) {
            /* translators: %d: maximum number of columns */
            return self::fail(sprintf(__('Choose between 1 and %d columns for a live posts table.', 'wpdatatables'), self::MAX_FIELDS));
        }
        foreach ($fields as $field) {
            if (!is_string($field) || !isset($available[$field])) {
                /* translators: 1: requested column key, 2: content type label, 3: list of available column keys */
                return self::fail(sprintf(__('The column “%1$s” is not available for %2$s. Available columns: %3$s.', 'wpdatatables'), sanitize_text_field(is_string($field) ? $field : ''), $types[$type]->labels->name, implode(', ', array_keys($available))));
            }
        }
        if (count(array_unique($fields)) !== count($fields)) return self::fail(__('Each column can be used once in a live posts table.', 'wpdatatables'));
        $filter = self::filter($input['filter'] ?? [], $type, $types[$type]->labels->name);
        if (is_wp_error($filter)) return $filter;
        return ['kind'=>'wp_posts','title'=>$title,'postType'=>$type,'skin'=>$skin,'fields'=>array_values($fields),'filter'=>$filter];
    }
    /** Term filter: taxonomy slug plus term names or slugs, resolved to slugs of existing terms. */
    private static function filter($input, string $type, string $typeLabel) {
        if ($input === null || $input === []) return [];
        if (!is_array($input) || array_keys($input) !== range(0, count($input) - 1) || count($input) > self::MAX_FILTERS) {
            /* translators: %d: maximum number of filters */
            return self::fail(sprintf(__('A live posts table can be narrowed by up to %d taxonomies.', 'wpdatatables'), self::MAX_FILTERS));
        }
        $taxonomies = self::taxonomies($type); $clean = [];
        foreach ($input as $clause) {
            $slug = is_array($clause) && is_string($clause['taxonomy'] ?? null) ? $clause['taxonomy'] : '';
            if (!isset($taxonomies[$slug]) || isset($clean[$slug])) {
                /* translators: 1: requested taxonomy, 2: content type label, 3: list of available taxonomies */
                return self::fail(sprintf(__('“%1$s” cannot be used to filter %2$s. Available taxonomies: %3$s.', 'wpdatatables'), sanitize_text_field($slug), $typeLabel, $taxonomies ? implode(', ', array_keys($taxonomies)) : __('none', 'wpdatatables')));
            }
            $terms = $clause['terms'] ?? null;
            if (!is_array($terms) || !$terms || count($terms) > self::MAX_FILTER_TERMS) {
                /* translators: 1: maximum number of terms, 2: taxonomy label */
                return self::fail(sprintf(__('Choose between 1 and %1$d terms of %2$s for the filter.', 'wpdatatables'), self::MAX_FILTER_TERMS, $taxonomies[$slug]->labels->name));
            }
            $slugs = [];
            foreach ($terms as $term) {
                $found = is_string($term) && $term !== '' ? (get_term_by('slug', sanitize_title($term), $slug) ?: get_term_by('name', $term, $slug)) : false;
                if (!$found) {
                    /* translators: 1: requested term, 2: taxonomy label */
                    return self::fail(sprintf(__('The term “%1$s” was not found in %2$s. Check the name and try again.', 'wpdatatables'), sanitize_text_field(is_string($term) ? $term : ''), $taxonomies[$slug]->labels->name));
                }
                $slugs[$found->slug] = sanitize_text_field($found->name);
            }
            $clean[$slug] = ['taxonomy'=>$slug, 'terms'=>array_keys($slugs), 'label'=>sanitize_text_field($taxonomies[$slug]->labels->name).': '.implode(', ', $slugs)];
        }
        return array_values($clean);
    }
    private static function query(array $recipe, int $limit): array {
        $args = ['post_type'=>$recipe['postType'],'post_status'=>'publish','has_password'=>false,'posts_per_page'=>$limit,'orderby'=>'date','order'=>'DESC','ignore_sticky_posts'=>true];
        // The clause shape the native builder stores and reads back.
        foreach ($recipe['filter'] as $clause) $args['tax_query'][] = ['taxonomy'=>$clause['taxonomy'],'field'=>'slug','terms'=>$clause['terms'],'operator'=>'IN'];
        return $args;
    }
    private static function cell(\WP_Post $post, string $field): string {
        switch ($field) {
            case 'post_title': return $post->post_title;
            case 'post_author': return (string) get_the_author_meta('display_name', $post->post_author);
            case 'post_date': return (string) get_the_date('', $post);
            case 'post_modified': return (string) get_the_modified_date('', $post);
            case 'post_excerpt': return $post->post_excerpt;
            case 'post_name': return $post->post_name;
            case 'post_status': return $post->post_status;
            case 'comment_count': return (string) (int) $post->comment_count;
            case 'featured_image': return (string) get_the_post_thumbnail_url($post, 'medium');
        }
        if (strpos($field, 'meta:') === 0) {
            // Same read as the native renderer, so the preview matches the saved table.
            $value = function_exists('get_field') ? get_field(substr($field, 5), $post->ID) : get_post_meta($post->ID, substr($field, 5), true);
            if (is_array($value)) $value = implode(', ', array_filter($value, 'is_scalar'));
            return is_scalar($value) ? (string) $value : '';
        }
        $taxonomy = self::fieldTaxonomy($field);
        if ($taxonomy === null) return '';
        $terms = wp_get_post_terms($post->ID, $taxonomy, ['fields'=>'names']);
        return is_wp_error($terms) ? '' : implode(', ', $terms);
    }
    public static function prepare($input) {
        $recipe = self::validate($input); if (is_wp_error($recipe)) return $recipe;
        $type = self::types()[$recipe['postType']];
        $query = new \WP_Query(self::query($recipe, self::PREVIEW_ROWS));
        $total = (int) $query->found_posts;
        $bounds = self::bounds($recipe, $total); if (is_wp_error($bounds)) return $bounds;
        $labels = self::fields($recipe['postType']);
        $postType = $recipe['postType'];
        $recipe['columns'] = array_map(static function ($key) use ($labels, $postType) { return ['name'=>$labels[$key], 'type'=>self::type($postType, $key)]; }, $recipe['fields']);
        $recipe['rows'] = [];
        foreach ($query->posts as $post) {
            $row = [];
            foreach ($recipe['fields'] as $i=>$key) {
                $value = wp_html_excerpt(wp_strip_all_tags(self::cell($post, $key)), 250, '…');
                $row[] = $recipe['columns'][$i]['type'] === 'string' || is_numeric($value) ? $value : '';
            }
            $recipe['rows'][] = $row;
        }
        $recipe['total'] = $total;
        $recipe['typeLabel'] = sanitize_text_field($type->labels->name);
        return $recipe;
    }
    public static function create(array $recipe): int {
        // Recheck edition, actor and live source on Apply, not only when the model proposed it.
        $checked=self::prepare($recipe); if (is_wp_error($checked)) throw new \RuntimeException('Posts source unavailable');
        require_once Edition::mcpFile('Helpers/McpHelpers/WdtmcpAbilitiesHelper.php');
        require_once Edition::abilityFile('create-table-from-source');
        \wdtmcp_bootstrap_file_abilities();
        $args=self::query($checked,-1);
        $labels=array_combine($checked['fields'],array_column($checked['columns'],'name'));
        foreach ($checked['fields'] as $field) if (self::header($field)!==$field) $args['customFieldColumns'][]=['cf'=>self::header($field),'column_header'=>$labels[$field]];
        $content=wp_json_encode($args);
        $parsed=\WDTConfigController::tryCreateTable('wp_posts_query',$content,'');
        if (!empty($parsed->error) || empty($parsed->table)) throw new \RuntimeException('Posts source unreadable');
        $table=\wdtmcp_default_source_table_config();
        $table->title=$checked['title']; $table->table_type='wp_posts_query'; $table->content=$content;
        $table->server_side=1; $table->responsive=1; $table->filtering=1; $table->sorting=1; $table->tableSkin=$checked['skin'];
        $table=\WDTConfigController::sanitizeTableConfig($table);
        \WDTConfigController::saveTableToDB($table);
        global $wpdb; $id=(int)($table->id??$wpdb->insert_id);
        if (!$id || $wpdb->last_error) throw new \RuntimeException('Posts table save failed');
        \WDTConfigController::saveColumns([], $parsed->table, $id);
        $hiddenPosition=count($checked['fields']); $headers=array_map([self::class,'header'],$checked['fields']);
        foreach (\WDTConfigController::loadColumnsFromDB($id) as $column) {
            $position=array_search($column->orig_header,$headers,true);
            $config=['id'=>(int)$column->id,'table_id'=>$id,'visible'=>$position===false?0:1,'pos'=>$position===false?$hiddenPosition++:$position];
            if ($position!==false) $config['display_header']=$checked['columns'][$position]['name'];
            $field=$position===false?'':$checked['fields'][$position];
            if ($field!=='' && self::header($field)!==$field) {
                // The native server-side sort cannot order by a custom column, and its filter reads one as post meta.
                $settings=json_decode((string)($column->advanced_settings??''),true); if (!is_array($settings)) $settings=[];
                $settings['sorting']=0; $config['advanced_settings']=wp_json_encode($settings);
                if (strpos($field,'meta:')!==0) $config['filter_type']='none';
                if ($field==='featured_image') $config['column_type']='image';
            }
            if ($field!=='' && $checked['columns'][$position]['type']!=='string') $config['column_type']=$checked['columns'][$position]['type'];
            \WDTConfigController::saveSingleColumn($config);
        }
        do_action('wpdatatables_after_save_table', $id);
        return $id;
    }
}
