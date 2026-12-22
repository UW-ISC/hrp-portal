<?php
namespace WPDataTables\Services\Tabella;

use WP_Error;

defined('ABSPATH') or die('Access denied.');

/** Preparation adapter over native source readers/creators. Uploads remain WordPress Media uploads. */
final class SourceService
{
    const MAX_BYTES = 5242880;
    private static function error($message) { return new WP_Error('tabella_source', $message, ['status'=>400]); }
    public static function supported(): bool {
        return Access::canUse() && Edition::supports('sources') && Edition::permissions()->canCreateTables();
    }
    private static function bootstrap(): void { Edition::loadSourceHelpers(); }
    /** Resolve a permitted local attachment or a bounded, public HTTP GET. Never persist a download. */
    private static function open(array $source) {
        if(in_array($source['type']??'',['ivyforms','forminator'],true))return Edition::supports('forms')&&in_array($source['type'],Edition::sourceTypes(),true)?FormSourceService::open($source):self::error(__('This form source is not available in this edition.', 'wpdatatables'));
        if(!function_exists('wdtmcp_validate_public_remote_source_url'))Edition::loadUrlValidator();
        $id=$source['attachmentId']??0;$url=$source['url']??'';$type=$source['type']??'auto';$auto=$type==='auto';
        if ($type!=='auto' && !in_array($type,array_intersect(['csv','xls','json'],Edition::sourceTypes()),true)) return self::error(__('Choose CSV, Excel or a public JSON API. Private APIs and nested data use the existing source editor.', 'wpdatatables'));
        if ($id) {
            if (!is_int($id)||!current_user_can('upload_files')||!current_user_can('edit_post',$id)||get_post_type($id)!=='attachment') return self::error(__('This media file is unavailable to your account.', 'wpdatatables'));
            $path=get_attached_file($id);$uploads=wp_upload_dir();$real=$path?realpath($path):false;$base=realpath($uploads['basedir']);
            if (!$real||!$base||strpos($real,$base.DIRECTORY_SEPARATOR)!==0||!is_readable($real)) return self::error(__('Choose a local file from the WordPress Media Library.', 'wpdatatables'));
            $ext=strtolower(pathinfo($real,PATHINFO_EXTENSION));
            if($auto){if(!in_array($ext,['csv','xls','xlsx','ods','json'],true))return self::error(__('Choose CSV, Excel or a public JSON API.', 'wpdatatables'));$type=in_array($ext,['xls','xlsx','ods'],true)?'xls':$ext;}
            if (!in_array($ext,$type==='xls'?['xls','xlsx','ods']:[$type],true)) return self::error(__('The selected file does not match its source type.', 'wpdatatables'));
            if(filesize($real)>self::MAX_BYTES)return self::error((Edition::supports('source_import') ? __('This first source preview accepts files up to 5 MB. Use the existing importer for larger files.','wpdatatables') : __('This first source preview accepts files up to 5 MB. Use the table wizard for larger files.','wpdatatables')));
            require_once ABSPATH.'wp-admin/includes/file.php';$path=wp_tempnam('tabella-source');
            if(!$path)return self::error(__('A temporary file could not be created.','wpdatatables'));
            $next=$path.'.'.$ext;rename($path,$next);$path=$next;
            $in=fopen($real,'rb');$out=fopen($path,'wb');
            if(!$in||!$out){if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);unlink($path);return self::error(__('The media file could not be read.','wpdatatables'));}
            stream_copy_to_stream($in,$out,self::MAX_BYTES+1);fclose($in);fclose($out);
            $url=wp_get_attachment_url($id);$temporary=true;
        } else {
            if (!is_string($url)||strlen($url)>2000||!filter_var($url,FILTER_VALIDATE_URL)||parse_url($url,PHP_URL_USER)||parse_url($url,PHP_URL_PASS)) return self::error(__('Enter a public URL without credentials.', 'wpdatatables'));
            $check=\wdtmcp_validate_public_remote_source_url($url);if(is_wp_error($check))return self::error(__('This URL is not a permitted public data source.', 'wpdatatables'));
            // Public Google Sheets export; credentials/private sheets stay in the established editor.
            $fetch=$url;
            if (!Edition::supports('google_sheets') && preg_match('~^https?://docs\.google\.com/spreadsheets/~i',$url)) return self::error(PremiumBoundary::message('google_sheets') ?: __('Google Sheets sources are not available in this edition. Use a CSV, Excel or JSON file or URL.', 'wpdatatables'));
            if (preg_match('~^https://docs\.google\.com/spreadsheets/d/(?!e/)([a-zA-Z0-9_-]+)/~',$url,$m)) {
                $gid='0';if(preg_match('/[?#&]gid=(\d+)/',$url,$g))$gid=$g[1];
                $fetch='https://docs.google.com/spreadsheets/d/'.$m[1].'/export?format=csv&gid='.$gid;
                $type='csv';$url=$fetch;
            } elseif (preg_match('~^https://docs\.google\.com/spreadsheets/d/e/([a-zA-Z0-9_-]+)/pub~',$url,$m)) {
                // A sheet published to the web: read its CSV output instead of the HTML page.
                $fetch='https://docs.google.com/spreadsheets/d/e/'.$m[1].'/pub?output=csv'.(preg_match('/[?#&]gid=(\d+)/',$url,$g)?'&gid='.$g[1]:'');
                $type='csv';$url=$fetch;
            }
            // Validate each redirect with the stricter public-address policy, including same-site URLs.
            for($hop=0;$hop<4;$hop++) {
                if(is_wp_error(\wdtmcp_validate_public_remote_source_url($fetch)))return self::error(__('The source redirects to an address that is not public.','wpdatatables'));
                $response=wp_safe_remote_get($fetch,['timeout'=>15,'redirection'=>0,'limit_response_size'=>self::MAX_BYTES+1,'cookies'=>[]]);
                if(is_wp_error($response)||!in_array(wp_remote_retrieve_response_code($response),[301,302,303,307,308],true))break;
                $location=wp_remote_retrieve_header($response,'location');if(!is_string($location)||!$location)break;
                $fetch=\WP_Http::make_absolute_url($location,$fetch);
            }
            if(is_wp_error($response)||wp_remote_retrieve_response_code($response)!==200)return self::error(__('The source could not be read. Check that it is public and returns data, not a sign-in page.', 'wpdatatables'));
            $body=wp_remote_retrieve_body($response);
            if(preg_match('/<!doctype\s+html|<html\b/i',substr(ltrim($body),0,512)))return self::error(__('The URL returned a web page, not a data file. Publish the sheet or provide a direct CSV/Excel/JSON URL.','wpdatatables'));
            if(strlen($body)>self::MAX_BYTES||!strlen($body))return self::error((Edition::supports('source_import') ? __('This first source preview accepts files up to 5 MB. Use the existing importer for larger files.', 'wpdatatables') : __('This first source preview accepts files up to 5 MB. Use the table wizard for larger files.', 'wpdatatables')));
            require_once ABSPATH.'wp-admin/includes/file.php';$path=wp_tempnam('tabella-source');
            if(!$path)return self::error(__('A temporary file could not be created.', 'wpdatatables'));
            if($auto){$extension=strtolower(pathinfo(parse_url($fetch,PHP_URL_PATH),PATHINFO_EXTENSION));$contentType=strtolower((string)wp_remote_retrieve_header($response,'content-type'));$type=in_array($extension,['xls','xlsx','ods'],true)||strpos($contentType,'spreadsheet')!==false||strpos($contentType,'excel')!==false?'xls':(($extension==='json'||strpos($contentType,'json')!==false||preg_match('/^[\s]*[\[{]/',$body))?'json':'csv');}
            $ext=$type==='xls'?(in_array(strtolower(pathinfo(parse_url($fetch,PHP_URL_PATH),PATHINFO_EXTENSION)),['xls','ods'],true)?strtolower(pathinfo(parse_url($fetch,PHP_URL_PATH),PATHINFO_EXTENSION)):'xlsx'):$type;
            $next=$path.'.'.$ext;rename($path,$next);$path=$next;file_put_contents($path,$body);$temporary=true;
        }
        if($temporary)register_shutdown_function(static function()use($path){if(is_file($path))unlink($path);});
        if(filesize($path)>self::MAX_BYTES||filesize($path)===0){if($temporary)unlink($path);return self::error((Edition::supports('source_import') ? __('This first source preview accepts non-empty files up to 5 MB. Use the existing importer for larger files.', 'wpdatatables') : __('This first source preview accepts non-empty files up to 5 MB. Use the table wizard for larger files.', 'wpdatatables')));}
        if(in_array(strtolower(pathinfo($path,PATHINFO_EXTENSION)),['xlsx','ods'],true)) {
            $zip=new \ZipArchive();$size=0;
            if($zip->open($path)!==true){if($temporary)unlink($path);return self::error(__('The spreadsheet archive could not be read.', 'wpdatatables'));}
            if($zip->numFiles>2000){$zip->close();if($temporary)unlink($path);return self::error((Edition::supports('source_import') ? __('This spreadsheet has too many internal files for the preview. Use the existing importer.','wpdatatables') : __('This spreadsheet has too many internal files for the preview. Use the table wizard.','wpdatatables')));}
            for($i=0;$i<$zip->numFiles;$i++){$info=$zip->statIndex($i);$size+=$info['size'];} $zip->close();
            if($size>20*1024*1024){if($temporary)unlink($path);return self::error((Edition::supports('source_import') ? __('The expanded spreadsheet is too large for this preview. Use the existing importer.', 'wpdatatables') : __('The expanded spreadsheet is too large for this preview. Use the table wizard.', 'wpdatatables')));}
        }
        return ['path'=>$path,'temporary'=>$temporary,'url'=>$url,'type'=>$type,'hash'=>hash_file('sha256',$path),'bytes'=>filesize($path)];
    }
    /** The address the native Google Spreadsheet source expects for a public sheet link, or null. */
    private static function googleSheetUrl(string $url): ?string {
        if(!Edition::supports('google_sheets')||!preg_match('~^https://docs\.google\.com/spreadsheets/d/(e/)?([a-zA-Z0-9_-]+)/~',$url,$m))return null;
        $gid=preg_match('/[?#&]gid=(\d+)/',$url,$g)?$g[1]:null;
        if($m[1])return 'https://docs.google.com/spreadsheets/d/e/'.$m[2].'/pubhtml'.($gid!==null?'?gid='.$gid:'');
        return 'https://docs.google.com/spreadsheets/d/'.$m[2].'/edit#gid='.($gid??'0');
    }
    /**
     * A Google Sheets link becomes a native Google Spreadsheet table when the native reader returns the previewed columns,
     * which needs the sheet published to the web. A sheet that is only shared by link stays a CSV link.
     */
    private static function createLinked(array $args,$parsed,int $columns) {
        $sheet=empty($args['attachment_id'])?self::googleSheetUrl((string)($args['source_url']??'')):null;
        if($sheet!==null&&\wdtmcp_is_integration_file_available('google_sheet_api')) {
            try {
                $rows=\WPDataTables\Common\Helpers\DataImportHelper::extractGoogleSpreadsheetArray($sheet);
                $first=is_array($rows)?reset($rows):null;
                if(is_array($first)&&count($first)===$columns&&strpos((string)key($first),'<')===false) {
                    $native=\wdtmcp_execute_create_table_from_source(['source_type'=>'google_spreadsheet','source_url'=>$sheet]+$args);
                    if(!is_wp_error($native))return $native;
                }
            } catch(\Throwable $e) {}
        }
        return Edition::createLinkedTable($args,$parsed);
    }
    /** Only opt-in Tabella remote sources use this path on subsequent native renders. */
    public static function managedSnapshot(int $id,string $url) {
        if(!$id)return null;global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare("SELECT content,table_type,advanced_settings FROM {$wpdb->prefix}wpdatatables WHERE id=%d",$id),ARRAY_A);
        if(!$row||empty(json_decode($row['advanced_settings'],true)['tabella_public_source']))return null;
        if(!in_array($row['table_type'],['csv','xls','json'],true)||$row['content']!==$url)throw new \RuntimeException(__('This source changed. Review its public URL in the table editor.','wpdatatables'));
        $file=self::open(['url'=>$url,'type'=>$row['table_type']]);
        if(is_wp_error($file))throw new \RuntimeException($file->get_error_message());
        register_shutdown_function(static function()use($file){self::close($file);});
        return $file;
    }
    private static function close(array $file): void {if($file['temporary']&&is_file($file['path']))unlink($file['path']);}
    private static function read(array $file) {
        if(!empty($file['form']))return $file['parsed'];
        // Native reader, no save-and-preview. File paths never come from a model.
        if($file['type']==='json') {
            // The legacy JSON loader expects an HTTP URL. Decode the already bounded snapshot,
            // then reuse its native array/column builder without a second unrestricted fetch.
            $rows=json_decode(file_get_contents($file['path']),true,32);
            if(!is_array($rows)||!$rows||count($rows)>10000||array_keys($rows)!==range(0,count($rows)-1))return self::error(__('Use a JSON array of records (up to 10,000 rows). Nested API responses use the existing source editor.','wpdatatables'));
            foreach($rows as $row){if(!is_array($row)||count($row)>100)return self::error(__('Use flat JSON records with up to 100 columns.','wpdatatables'));foreach($row as $cell)if(!is_scalar($cell)&&$cell!==null)return self::error(__('Nested API responses use the existing source editor.','wpdatatables'));}
            $result=new \stdClass();$result->table=new \WPDataTable();$result->table->arrayBasedConstruct($rows,['tableType'=>'json']);return $result;
        }
        $result=Edition::readSourceFile($file['type'],$file['path']);
        if(!empty($result->error)||empty($result->table))return self::error(__('The native reader could not recognize this data. Check the header row and format, or use the source editor for nested APIs.', 'wpdatatables'));
        return $result;
    }
    public static function prepare($input,$revision) {
        if(!self::supported())return self::error(__('Source preparation is not available for this account or edition. Use the existing table constructor.', 'wpdatatables'));
        if(!is_array($input)||!is_string($revision)||!DraftService::lock())return DraftService::conflict();
        $file=null;
        try {
            self::bootstrap();
            $draft=DraftService::get();if(($draft['revision']??'')!==$revision)return DraftService::conflict();
            if($draft && !in_array($draft['state']??'', ['', 'source_preview'],true))return self::error(__('Finish or discard the current draft before adding another source.', 'wpdatatables'));
            $title=$input['title']??__('My data table','wpdatatables');
            if(!is_string($title))return self::error(__('Enter a short table title.', 'wpdatatables'));
            $title=sanitize_text_field($title);
            if($title===''||strlen($title)>200)return self::error(__('Enter a short table title.', 'wpdatatables'));
            $source=['attachmentId'=>$input['attachmentId']??0,'url'=>$input['url']??'','type'=>$input['type']??'csv','title'=>$title];
            if(in_array($source['type'],['ivyforms','forminator'],true)){$source['formId']=$input['formId']??0;$source['fieldIds']=$input['fieldIds']??[];$source['form']=true;}
            $file=self::open($source);if(is_wp_error($file))return $file;
            $result=self::read($file);if(is_wp_error($result))return $result;
            $rows=$result->table->getDataRows();$keys=$result->table->getColumnKeys();
            if(count($keys)>100)return self::error(__('This preview supports up to 100 columns. Use the existing editor for this source.', 'wpdatatables'));
            $sample=[];foreach(array_slice($rows,0,20) as $row){$values=[];foreach($keys as $key)$values[]=wp_check_invalid_utf8(substr(wp_strip_all_tags((string)($row[$key]??'')),0,250),true);$sample[]=$values;}
            $source['url']=$file['url'];$source['type']=$file['type'];$source['hash']=$file['hash'];$source['bytes']=$file['bytes'];
            $source['columns']=!empty($file['form'])?array_map(static function($key)use($result){return sanitize_text_field($result->table->getColumn($key)->getTitle());},$keys):array_map('sanitize_text_field',$keys);$source['rows']=$sample;
            $source['canImport']=Edition::supports('source_import')&&in_array($file['type'],['csv','xls'],true)&&\wdtmcp_is_integration_file_available('update_manual_file');
            if($source['canImport']){$mapping=SourceMapping::inspect($file['path']);if(is_wp_error($mapping))$source['mappingWarning']=$mapping->get_error_message();else $source['mapping']=$mapping;}
            $draft['source']=$source;$draft['state']='source_preview';$draft['revision']=wp_generate_uuid4();$draft['updated']=time();$draft['accessScope']=Access::scopeHash();
            if(!DraftService::ownsLock())return DraftService::conflict();PlanService::sync($draft);DraftService::save($draft);return ['draft'=>PlanService::publicDraft($draft)];
        } catch(\Throwable $e){return self::error((Edition::supports('source_import') ? __('The source preview could not finish. Your file remains in Media Library; try the existing importer.', 'wpdatatables') : __('The source preview could not finish. Your file remains in Media Library; try the table wizard.', 'wpdatatables')));}
        finally{if(is_array($file))self::close($file);DraftService::unlock();}
    }
    public static function map($revision,$mapping) {
        if(!self::supported()||!is_string($revision)||!DraftService::lock())return DraftService::conflict();
        $file=null;
        try {
            self::bootstrap();$draft=DraftService::get();
            if(($draft['revision']??'')!==$revision||($draft['state']??'')!=='source_preview'||empty($draft['source']['canImport']))return DraftService::conflict();
            $file=self::open($draft['source']);if(is_wp_error($file))return $file;
            if(!hash_equals($draft['source']['hash'],$file['hash']))return self::error(__('The source changed. Refresh its preview before mapping columns.','wpdatatables'));
            $mapped=SourceMapping::inspect($file['path'],$mapping);if(is_wp_error($mapped))return $mapped;
            $draft['source']['mapping']=$mapped;$draft['source']['mappingReviewed']=true;$draft['revision']=wp_generate_uuid4();$draft['updated']=time();
            if(!DraftService::ownsLock())return DraftService::conflict();PlanService::sync($draft);DraftService::save($draft);return ['draft'=>PlanService::publicDraft($draft)];
        }catch(\Throwable $e){return self::error(__('The column mapping could not be checked. Nothing was created.','wpdatatables'));}
        finally{if(is_array($file))self::close($file);DraftService::unlock();}
    }
    public static function apply($revision,$mode) {
        if(!self::supported()||!is_string($revision)||!in_array($mode,['link','import'],true)||!DraftService::lock())return DraftService::conflict();
        $file=null;
        try {
            self::bootstrap();
            $draft=DraftService::get();if(($draft['revision']??'')!==$revision)return DraftService::conflict();
            if(($draft['state']??'')==='source_created')return ['draft'=>PlanService::publicDraft($draft)];
            if(($draft['state']??'')!=='source_preview')return DraftService::conflict();
            $source=$draft['source'];if($mode==='import'&&empty($source['canImport']))return self::error(__('Database import is not supported for this source or edition.', 'wpdatatables'));
            $file=self::open($source);if(is_wp_error($file))return $file;
            if(!hash_equals($source['hash'],$file['hash']))return self::error(__('The source changed after preview. Add it again and review the new data before saving.', 'wpdatatables'));
            $parsed=self::read($file);if(is_wp_error($parsed))return $parsed;
            $mapping=null;
            if($mode==='import') {
                $reviewed=!empty($source['mappingReviewed']);
                $checked=SourceMapping::inspect($file['path'],$reviewed?$source['mapping']:null,true);
                if(is_wp_error($checked))return $checked;
                if($reviewed)$mapping=$checked;
            }
            if(!DraftService::ownsLock())return DraftService::conflict();
            $draft['state']='applying';$draft['updated']=time();PlanService::sync($draft);DraftService::save($draft);
            $args=['title'=>$source['title'],'source_type'=>$source['type'],'source_url'=>$file['url']];
            if($source['attachmentId']){$args['attachment_id']=$source['attachmentId'];unset($args['source_url']);}
            $result=!empty($file['form'])?FormSourceService::create($source,$file):($mode==='import'?\wdtmcp_execute_import_table_from_source($args,$file['path'],$mapping):self::createLinked($args,$parsed,count($source['columns'])));
            if(is_wp_error($result))throw new \RuntimeException('create');
            PlanService::complete($draft,'create_source',['kind'=>'table','id'=>(int)$result['table_id']],$revision);
            $draft['state']='source_created';$draft['tableId']=(int)$result['table_id'];$draft['source']['mode']=$mode;
            $draft['editorUrl']=admin_url('admin.php?page=wpdatatables-constructor&source'.($source['type']==='ivyforms'?'=ivyforms':'').'&table_id='.$draft['tableId']);
            if(!DraftService::ownsLock())return DraftService::conflict();PlanService::sync($draft);DraftService::save($draft);return ['draft'=>PlanService::publicDraft($draft)];
        }catch(\Throwable $e){if(isset($draft)&&($draft['state']??'')==='applying'){$draft['state']='needs_review';if(DraftService::ownsLock()){try{PlanService::sync($draft);DraftService::save($draft);}catch(\Throwable $ignored){}}}return self::error(__('Creation could not be confirmed. Check Browse Tables before trying again; a partial table may exist.', 'wpdatatables'));}
        finally{if(is_array($file))self::close($file);DraftService::unlock();}
    }
}
