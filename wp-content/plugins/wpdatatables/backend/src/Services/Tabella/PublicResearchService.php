<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');
/** Provider-independent connector research; no direct scraping, credentials or site context. */
final class PublicResearchService {
    public static function fingerprint(array $table): string {
        return hash('sha256',wp_json_encode([$table['columns']??[], $table['rows']??[]]));
    }
    public static function matches(array $research, $table): bool {
        return is_array($table) && is_string($research['snapshotHash']??null) && hash_equals($research['snapshotHash'],self::fingerprint($table));
    }
    public static function description(array $research): string {
        if(empty($research['sources']))return '';
        $lines=[__('Static public-data snapshot; review the cited sources for provenance and usage terms.', 'wpdatatables'),sanitize_textarea_field($research['summary']??'')];
        foreach(array_slice($research['sources'],0,5) as $source)$lines[]=sanitize_text_field($source['title']??'').': '.esc_url_raw($source['url']??'', ['https']);
        return implode("\n",$lines);
    }
    private static function clip(string $text, int $limit): string {
        $text=trim($text);
        return function_exists('mb_substr') ? mb_substr($text,0,$limit) : (string)wp_check_invalid_utf8(substr($text,0,$limit),true);
    }
    /** The connector sees only text this user typed in the conversation, plus a bare row count. */
    public static function query(string $latest, array $messages = [], int $rows = -1): string {
        $earlier=[]; $room=1500;
        $typed=array_values(array_filter($messages,static function($message){return is_array($message) && ($message['role']??'')==='user' && is_string($message['content']??null) && trim($message['content'])!=='';}));
        if ($typed && trim(end($typed)['content'])===trim($latest)) array_pop($typed);
        foreach (array_reverse(array_slice($typed,-3)) as $message) {
            $text=self::clip($message['content'],min(600,$room));
            if ($text==='') break;
            array_unshift($earlier,'- '.str_replace(["\r","\n"],' ',$text)); $room-=strlen($text);
            if ($room<=0) break;
        }
        $query=$earlier ? "Earlier messages from the same user in this conversation, oldest first, for context only:\n".implode("\n",$earlier)."\n\nCurrent request:\n".$latest : $latest;
        if ($rows>0) $query.="\n\nThe result fills a table that currently has ".$rows.' data rows. Unless the request asks for a different number of rows, return exactly '.$rows.'. Never return more than 20 data rows; if the request needs more, return table:null and explain what is available.';
        elseif ($rows===0) $query.="\n\nThe result fills an empty table. Never return more than 20 data rows; if the request needs more, return table:null and explain what is available.";
        return $query;
    }
    /** Why a researched table cannot be used; '' when DraftService::validate() should accept it. */
    public static function tableProblem($table): string {
        if (!is_array($table) || isset($table['kind']) || !is_array($table['columns']??null) || !is_array($table['rows']??null) || !is_string($table['title']??null)) return __('The source reply was not a plain data table.', 'wpdatatables');
        $columns=count($table['columns']); $rows=count($table['rows']);
        /* translators: %d: number of columns */
        if ($columns<1 || $columns>12) return sprintf(__('The source returned %d columns; 1 to 12 are supported.', 'wpdatatables'),$columns);
        /* translators: %d: number of rows */
        if ($rows>20) return sprintf(__('The source returned %d rows; at most 20 are supported.', 'wpdatatables'),$rows);
        if ($rows<1) return __('The source returned no data rows.', 'wpdatatables');
        $names=[]; $types=[];
        foreach ($table['columns'] as $column) {
            if (!is_array($column) || !is_string($column['name']??null) || !in_array($column['type']??null,['string','int','float'],true)) return __('The source returned a column without a usable name or type.', 'wpdatatables');
            $names[]=self::clip(sanitize_text_field($column['name']),60); $types[]=$column['type'];
        }
        foreach (array_values($table['rows']) as $n=>$row) {
            /* translators: %d: row number */
            if (!is_array($row) || count($row)!==$columns) return sprintf(__('Row %d of the source does not have a value for every column.', 'wpdatatables'),$n+1);
            foreach (array_values($row) as $i=>$cell) {
                $value=is_scalar($cell) && !is_bool($cell) ? sanitize_text_field((string)$cell) : null; $reason='';
                if ($value===null || strlen((string)$cell)>250) $reason=__('it is not a short plain value', 'wpdatatables');
                elseif ($types[$i]==='int' && (!preg_match('/^-?\d+$/D',$value) || abs((float)$value)>2147483647)) $reason=__('it is not a whole number within ±2,147,483,647', 'wpdatatables');
                elseif ($types[$i]==='float' && (!preg_match('/^-?\d+(\.\d{1,2})?$/D',$value) || abs((float)$value)>99999999.99)) $reason=__('it is not a plain number with at most 2 decimals', 'wpdatatables');
                elseif ($types[$i]==='string' && preg_match('/^[=+@\-]/',ltrim($value)) && !preg_match('/^-\d+(\.\d+)?$/D',$value)) $reason=__('text may not start with =, +, - or @', 'wpdatatables');
                /* translators: 1: column name, 2: row number, 3: cell value, 4: reason */
                if ($reason!=='') return sprintf(__('The source value in column “%1$s”, row %2$d (“%3$s”) cannot be used: %4$s.', 'wpdatatables'),$names[$i],$n+1,self::clip((string)$value,40),$reason);
            }
        }
        return '';
    }
    public static function citation(array $research): array {
        return array_intersect_key($research,array_flip(['summary','sources','retrievedAt','verification']));
    }
    /** One pending research per editor conversation, kept in the draft so later steps and retries reuse the same snapshot. */
    const FLOW_TTL = 1800;
    private static function fresh($flow, int $tableId): bool {
        return is_array($flow) && ($flow['table_id']??0)===$tableId && is_string($flow['token']??null) && ($flow['created']??0)>time()-self::FLOW_TTL;
    }
    public static function flow($token, int $tableId): ?array {
        $flow=DraftService::get()['researchFlow']??null;
        return is_string($token) && self::fresh($flow,$tableId) && hash_equals($flow['token'],$token) ? $flow : null;
    }
    /** The stored flow when it still holds a usable researched table for this editor. */
    public static function snapshot(int $tableId): ?array {
        $flow=DraftService::get()['researchFlow']??null;
        return self::fresh($flow,$tableId) && is_array($flow['research']['table']??null) ? $flow : null;
    }
    /** What the model is told about a stored snapshot before it decides to reuse it: shape only, no cell values. */
    public static function brief(array $flow): array {
        $table=$flow['research']['table']; $columns=[];
        foreach ($table['columns'] as $index=>$column) $columns[]=['index'=>$index,'name'=>$column['name'],'type'=>$column['type']];
        return ['title'=>$table['title'],'columns'=>$columns,'rows'=>count($table['rows']),'summary'=>$flow['research']['summary']??'','retrieved_at'=>$flow['research']['retrievedAt']??'','age_minutes'=>(int)floor((time()-$flow['created'])/60)];
    }
    /** Reuses the stored snapshot when the same question is asked again within the TTL. */
    public static function flowStart(int $tableId, string $query) {
        if (!DraftService::lock()) return DraftService::conflict();
        try {
            $draft=DraftService::get(); $flow=$draft['researchFlow']??null; $hash=hash('sha256',$query);
            if (self::fresh($flow,$tableId) && hash_equals((string)($flow['hash']??''),$hash)) return $flow;
            $flow=['token'=>wp_generate_uuid4(),'table_id'=>$tableId,'hash'=>$hash,'query'=>$query,'created'=>time(),'research'=>null];
            $draft['researchFlow']=$flow; $draft['updated']=time(); $draft['accessScope']=Access::scopeHash(); DraftService::save($draft);
            return $flow;
        } catch (\Throwable $error) { return DraftService::conflict(); }
        finally { DraftService::unlock(); }
    }
    public static function flowStore(string $token, array $research): bool {
        if (!DraftService::lock()) return false;
        try {
            $draft=DraftService::get();
            if (!is_string($draft['researchFlow']['token']??null) || !hash_equals($draft['researchFlow']['token'],$token)) return false;
            $draft['researchFlow']['research']=$research; $draft['updated']=time(); DraftService::save($draft);
            return true;
        } catch (\Throwable $error) { return false; }
        finally { DraftService::unlock(); }
    }
    public static function run($ai, string $request, string $model, ?RequestBudget $budget = null, bool $reserveReply = true): array {
        if (!Access::canUse() || !method_exists($ai,'researchPublicData')) return ['error'=>__('Public research is unavailable. Provide a source URL or file.', 'wpdatatables')];
        $shared=$budget!==null; $budget=$budget?:new RequestBudget(); $reserve=$shared&&$reserveReply;
        try {
            $budget->provider(3000,$reserve?2400:0);
            // Web search regularly outlasts the client default of 30 seconds; stay inside the foreground limit.
            $timeout=(int)max(15,min(75,floor($budget->remainingSeconds())-($reserve?25:8)));
            $result=$ai->researchPublicData($request,$model,$timeout);
            $budget->check();
        }
        catch (RequestBudgetExceeded $error) { throw $error; }
        catch (\WPDataTables\Services\Ai\ProviderRequestException $error) { throw $error; }
        catch (\Throwable $error) { return ['error'=>__('Public research failed. Provide a source URL or file, or try another model.', 'wpdatatables')]; }
        if(is_wp_error($result))return ['error'=>$result->get_error_message()];
        if(!is_array($result)||!is_string($result['summary']??null)||!is_array($result['sources']??null)||strlen($result['summary'])>3000)return ['error'=>__('The source reply was incomplete.', 'wpdatatables')];
        $sources=[];
        foreach(array_slice($result['sources'],0,5) as $source){
            if(!is_array($source)||!is_string($source['url']??null)||!is_string($source['title']??null))continue;
            $url=esc_url_raw($source['url'],['https']);$parts=wp_parse_url($url);
            if(!$url||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||strlen($url)>2000)continue;
            $sources[]=['title'=>sanitize_text_field(substr($source['title'],0,200)),'url'=>$url];
        }
        $table=null; $problem='';
        if(!empty($result['table'])){
            if(!$sources)$problem=__('The source reply did not cite a usable HTTPS source.', 'wpdatatables');
            else {
                $problem=self::tableProblem($result['table']);
                if($problem===''){$table=DraftService::validate($result['table']);if(is_wp_error($table)){$table=null;$problem=__('The source table could not be validated.', 'wpdatatables');}}
            }
        }
        return ['summary'=>sanitize_textarea_field($result['summary']),'sources'=>$sources,'table'=>$table,'tableProblem'=>$problem,'retrievedAt'=>gmdate('c'),'verification'=>'provider_researched_review_sources'];
    }
}
