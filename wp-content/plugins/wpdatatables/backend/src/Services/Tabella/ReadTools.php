<?php
namespace WPDataTables\Services\Tabella;


defined('ABSPATH') or die('Access denied.');

/** Narrow metadata adapter over the same facades/services used by the admin and MCP. */
final class ReadTools
{
    private $permissions;
    public function __construct($permissions = null) {
        $this->permissions = $permissions ?: Edition::permissions();
    }
    private function canList(string $kind): bool {
        if (!$this->permissions) return current_user_can('manage_options');
        return $kind === 'table' ? $this->permissions->canListTables() : $this->permissions->canListCharts();
    }
    private function allowed(string $kind): ?array {
        if (!$this->permissions) return current_user_can('manage_options') ? null : [];
        return $kind === 'table' ? $this->permissions->getAllowedTableIds() : $this->permissions->getAllowedChartIds();
    }
    private function canRead(string $kind, int $id): bool {
        if (!$this->permissions) return current_user_can('manage_options');
        return $kind === 'table' ? $this->permissions->canReadTable($id) : $this->permissions->canReadChart($id);
    }
    public function catalog(): array {
        $tools = [];
        foreach (['table','chart'] as $kind) {
            if (!$this->canList($kind)) continue;
            $tools[] = ['name'=>'list_'.$kind.'s', 'input'=>['search'=>'optional title text', 'page'=>'positive integer, default 1'], 'description'=>'List permitted '.$kind.' metadata, 30 items per page. No row data.'];
            $tools[] = ['name'=>'find_'.$kind.'s','input'=>['query'=>'required name, description keywords or ID (up to 200 characters)','page'=>'positive integer, default 1'],'description'=>'Rank permitted metadata using words, plurals and small typos; tables include stored descriptions, charts titles only. Up to500 permitted items scanned; top10 matches per page; the first 3 table matches include their columns (key, label, type), so they need no separate inspect for column keys. No row-content search. Clarify ambiguous matches.'];
            $tools[] = ['name'=>'inspect_'.$kind, 'input'=>['id'=>'positive integer'], 'description'=>'Inspect permitted '.$kind.' configuration summary. No row data, source URLs or SQL.'];
        }
        if(Edition::supports('forms') && current_user_can('manage_options') && SourceService::supported())$tools[]=['name'=>'list_forms','input'=>[],'description'=>'List up to100 eligible IvyForms/Forminator forms per provider; metadata only. Use Add data to select fields and preview submissions.'];
        return array_values(array_filter($tools, static function ($tool) { return in_array($tool['name'], Edition::readTools(), true); }));
    }
    private function text($value, int $limit = 200): string {
        $text = sanitize_text_field(is_scalar($value) ? (string)$value : '');
        return function_exists('mb_substr') ? mb_substr($text, 0, $limit) : substr($text, 0, $limit);
    }
    private function item(string $kind, array $row): array {
        $id = (int)$row['id'];
        return ['id'=>$id, 'title'=>$this->text($row['title'] ?? ''), 'kind'=>$kind,
            'type'=>$this->text($row[$kind === 'table' ? 'table_type' : 'type'] ?? '', 60),
            'editorUrl'=>admin_url($kind === 'table' ? 'admin.php?page=wpdatatables-constructor&source'.(($row['table_type']??'')==='simple'?'&simple':(($row['table_type']??'')==='ivyforms'?'=ivyforms':'')).'&table_id='.$id : 'admin.php?page=wpdatatables-chart-wizard&chart_id='.$id.'&engine='.rawurlencode($row['engine'] ?? ''))];
    }
    /** Load only final-page chart metadata, never cached render data or source rows. */
    private function chartItems(array $items): array {
        if (!$items) return [];
        // Callers already filtered every ID through the current browse allow-list.
        // Like the table-description projection below, this works in Free and paid builds.
        global $wpdb;
        $ids = array_column($items, 'id');
        $marks = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, engine, type FROM {$wpdb->prefix}wpdatacharts WHERE id IN ($marks)", $ids), ARRAY_A);
        $metadata = [];
        foreach ((array)$rows as $row) $metadata[(int)$row['id']] = $row;
        foreach ($items as &$item) {
            if (isset($metadata[$item['id']])) {
                $item = array_merge($item, $this->item('chart', array_merge($item, $metadata[$item['id']])));
            }
        }
        unset($item);
        return $items;
    }
    private function find(string $kind,array $input): array {
        if(!$this->canList($kind))return ['error'=>__('You do not have access to these items.','wpdatatables')];
        if(!is_string($input['query']??null)||strlen($input['query'])>800||!trim($input['query']))return ['error'=>__('Enter a short name or description to find.','wpdatatables')];
        $page=$input['page']??1;if(!is_int($page)||$page<1||$page>50)return ['error'=>__('Invalid page.','wpdatatables')];
        $query=$this->text($input['query'],200);$allowed=$this->allowed($kind);
        $rows=$kind==='table'?\WPDataTable::getAllTables():\WPDataChart::getAll();$candidates=[];$truncated=false;
        foreach((array)$rows as $row){$row=(array)$row;$id=(int)($row['id']??0);if(!$id||($allowed!==null&&!in_array($id,$allowed,true)))continue;if(count($candidates)===500){$truncated=true;break;}$candidates[$id]=$row;}
        // Fetch only authorized descriptions; never select SQL, source URLs, cached rows or credentials.
        $descriptions=[];
        if($kind==='table'&&$candidates){global $wpdb;
            $ids=array_keys($candidates);$marks=implode(',',array_fill(0,count($ids),'%d'));
            $metadata=$wpdb->get_results($wpdb->prepare("SELECT id,advanced_settings FROM {$wpdb->prefix}wpdatatables WHERE id IN ($marks)",$ids),ARRAY_A);
            foreach((array)$metadata as $row){$settings=json_decode($row['advanced_settings'],true);$descriptions[(int)$row['id']]=$this->text($settings['table_description']??'',1000);}
        }
        $items=[];
        foreach($candidates as $id=>$row){$item=$this->item($kind,$row);$description=$descriptions[$id]??'';$rank=MetadataMatcher::rank($query,$item,$description);if(!$rank['score'])continue;
            $item['description']=$this->text($description,240);$item['matchedFields']=$rank['matchedFields'];$item['_rank']=$rank['score'];$items[]=$item;
        }
        usort($items,static function($a,$b){return ($b['_rank']<=>$a['_rank'])?:($a['id']<=>$b['id']);});
        $ambiguous=count($items)>1&&$items[0]['_rank']-$items[1]['_rank']<12;
        $total=count($items);$items=array_slice($items,($page-1)*10,10);foreach($items as &$item)unset($item['_rank']);unset($item);
        if ($kind === 'chart') $items = $this->chartItems($items);
        else foreach (array_slice(array_keys($items), 0, 3) as $i) {
            if (!$this->canRead('table', $items[$i]['id'])) continue;
            try { $data = Edition::tableWithColumns($items[$i]['id']); } catch (\Throwable $error) { continue; }
            $items[$i]['columns'] = [];
            $items[$i]['columnsTruncated'] = count((array)($data['columns'] ?? [])) > 40;
            foreach (array_slice((array)($data['columns'] ?? []), 0, 40) as $column) {
                $column = (array)$column;
                $items[$i]['columns'][] = ['key'=>$this->text($column['orig_header'] ?? ''), 'label'=>$this->text($column['display_header'] ?? ''), 'type'=>$this->text($column['column_type'] ?? '',40)];
            }
        }
        return ['items'=>$items,'total'=>$total,'page'=>$page,'hasMore'=>$total>$page*10,'scanned'=>count($candidates),'truncated'=>$truncated,'ambiguous'=>$ambiguous,'scope'=>__('Metadata matches only; table rows were not searched. If several candidates fit, ask which one to open.','wpdatatables')];
    }
    public function run($call): array {
        if (!is_array($call) || !isset($call['name']) || !is_string($call['name']) || !in_array($call['name'], Edition::readTools(), true)) return ['error'=>__('That operation is not available.', 'wpdatatables')];
        if($call['name']==='list_forms')return Edition::supports('forms')?FormSourceService::catalog():['error'=>__('That operation is not available.', 'wpdatatables')];
        $name = $call['name']; $kind = strpos($name, 'chart') !== false ? 'chart' : 'table';
        $input = $call['input'] ?? [];
        if (!is_array($input)) return ['error'=>__('Invalid operation input.', 'wpdatatables')];
        try {
            if (strpos($name, 'find_') === 0) return $this->find($kind,$input);
            if (strpos($name, 'list_') === 0) {
                if (!$this->canList($kind)) return ['error'=>__('You do not have access to these items.', 'wpdatatables')];
                if (isset($input['search']) && !is_string($input['search'])) return ['error'=>__('Invalid search.', 'wpdatatables')];
                $page = $input['page'] ?? 1;
                if (!is_int($page) || $page < 1 || $page > 10000) return ['error'=>__('Invalid page.', 'wpdatatables')];
                $search = $this->text($input['search'] ?? '', 100); $allowed = $this->allowed($kind);
                $rows = $kind === 'table' ? \WPDataTable::getAllTables() : \WPDataChart::getAll();
                $items = [];
                foreach ((array)$rows as $row) {
                    $row = (array)$row; $id = (int)($row['id'] ?? 0);
                    if (!$id || ($allowed !== null && !in_array($id, $allowed, true))) continue;
                    if ($search !== '' && stripos((string)($row['title'] ?? ''), $search) === false && (string)$id !== $search) continue;
                    $items[] = $this->item($kind, $row);
                }
                $total = count($items);
                $items = array_slice($items, ($page-1)*30, 30);
                if ($kind === 'chart') $items = $this->chartItems($items);
                return ['items'=>$items, 'total'=>$total, 'page'=>$page, 'hasMore'=>$total>$page*30];
            }
            $id = $input['id'] ?? 0;
            if (!is_int($id) || $id < 1 || !$this->canRead($kind, $id)) return ['error'=>__('This item is unavailable or you do not have permission to inspect it.', 'wpdatatables')];
            if ($kind === 'table') {
                $data = Edition::tableWithColumns($id); $row = $data['table']; $columns = $data['columns'];
                if (!$row) return ['error'=>__('Item not found.', 'wpdatatables')];
                $row['id'] = $id; $result = $this->item($kind, $row);
                foreach (array_diff(['sorting','filtering','pagination','responsive','server_side'], Edition::supports('column_filters') ? [] : ['filtering']) as $field) $result[$field] = !empty($row[$field]);
                $result['columns'] = [];
                foreach (array_slice((array)$columns, 0, 100) as $column) {
                    $column = (array)$column;
                    $result['columns'][] = ['key'=>$this->text($column['orig_header'] ?? ''), 'label'=>$this->text($column['display_header'] ?? ''), 'type'=>$this->text($column['column_type'] ?? '',40), 'visible'=>!empty($column['visible'])];
                }
                $result['columnsTruncated'] = count((array)$columns)>100;
                if (in_array($row['table_type'] ?? '', ['ivyforms', 'forminator', 'gravity', 'formidable'], true)) {
                    // Integration-owned entries must not be treated as ordinary database rows.
                    $result['entryEditing'] = 'native_form_plugin_only';
                    $result['sourceGuidance'] = __('This table is linked to a form integration. Use its existing editor for source changes and its form plugin for submission changes. Tabella can inspect table metadata; do not promise form-entry editing without a supported reviewed operation. New IvyForms/Forminator tables can use Add data, select a form and fields, preview, then explicitly create a linked table.', 'wpdatatables');
                }
                return $result;
            }
            $row = (array)\WPDataChart::getChartDataById($id);
            if (!$row) return ['error'=>__('Item not found.', 'wpdatatables')];
            $row['id'] = $id; $result = $this->item($kind, $row);
            foreach (['engine','width','height'] as $field) $result[$field] = $this->text($row[$field] ?? '', 60);
            $sourceId = (int)($row['wpdatatable_id'] ?? 0);
            if ($sourceId && $this->canRead('table', $sourceId)) {
                $result['tableId'] = $sourceId;
                $render = json_decode($row['json_render_data'] ?? '{}', true);
                $selected = is_array($render) ? ($render['selected_columns'] ?? []) : [];
                unset($render);
                $result['selectedColumns'] = array_map(function($value){ return $this->text($value); }, array_slice(is_array($selected) ? array_values($selected) : [],0,100));
            }
            // Never pass json_render_data: it may contain cached rows and arbitrary source content.
            return $result;
        } catch (\Throwable $error) { return ['error'=>__('I couldn’t inspect this item. Try opening its existing editor.', 'wpdatatables')]; }
    }
}
