<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Native Simple editor controls (toolbar classes, structure, merges, sizes, link/star, display settings) for live AI edits. */
final class SimpleLiveOps {
    const SETTINGS = [
        'show_title'=>'bool','show_table_description'=>'bool','simpleHeader'=>'bool','stripeTable'=>'bool','removeBorders'=>'bool',
        'cellPadding'=>[0,40],'borderCollapse'=>['collapse','separate'],'borderSpacing'=>[0,50],
        'simpleResponsive'=>'bool','scrollable'=>'bool','fixed_layout'=>'bool','word_wrap'=>'bool','verticalScroll'=>'bool','verticalScrollHeight'=>[50,3000],
    ];
    // Same order as the adapter calls the native setters, so cascades match.
    const SETTER_ORDER = ['simpleResponsive','scrollable','fixed_layout','word_wrap','verticalScroll','verticalScrollHeight','show_title','show_table_description','simpleHeader','stripeTable','cellPadding','removeBorders','borderCollapse','borderSpacing'];
    const GROUPS = [
        'align'=>['left','center','right','justify'],
        'valign'=>['top','middle','bottom'],
        'wrap'=>['wrap'=>'wpdt-wrap-text','overflow'=>'wpdt-overflow-text','clip'=>'wpdt-clip-text'],
    ];
    const PREFIXES = ['color'=>'wpdt-tc-','background'=>'wpdt-bc-','font_size'=>'wpdt-fs-','font_family'=>'wpdt-ff-','star_color'=>'wpdt-sc-'];

    public static function error() { return new \WP_Error('tabella_live_simple',__('This table adjustment could not be prepared safely. Please narrow your request and try again.','wpdatatables'),['status'=>400]); }
    private static function bool($v) { return $v===true||$v===1||$v==='1'; }

    public static function fonts(): array { return array_values(\WDTSettingsController::wdtGetSystemFonts()); }

    public static function snapshotSettings($settings) {
        if(!is_array($settings))return null;$out=[];
        foreach(self::SETTINGS as $key=>$rule){
            if(!array_key_exists($key,$settings))return null;$v=$settings[$key];
            if($rule==='bool'){if(!in_array($v,[0,1,'0','1',true,false],true))return null;$out[$key]=self::bool($v)?1:0;}
            elseif(is_string($rule[0])){if(!in_array($v,$rule,true))return null;$out[$key]=$v;}
            else{if(!is_numeric($v))return null;$out[$key]=(int)$v;}
        }
        return $out;
    }

    /** Mirrors the native setter cascades of table_config_object.js. */
    public static function simulate(array $state, array $requested): array {
        foreach(self::SETTER_ORDER as $key){
            if(!array_key_exists($key,$requested))continue;$v=$requested[$key];$state[$key]=$v;
            if($key==='simpleResponsive'&&$v===1){$state['scrollable']=0;$state['fixed_layout']=0;$state['word_wrap']=0;}
            if($key==='scrollable'&&$v===1){$state['fixed_layout']=0;$state['word_wrap']=0;}
            if($key==='fixed_layout'){if($v===1)$state['scrollable']=0;else $state['word_wrap']=0;}
            if($key==='verticalScroll'&&$v===0)$state['verticalScrollHeight']=600;
        }
        return $state;
    }

    public static function settings($requested, array $current) {
        if($requested===null||$requested===[])return [[],$current];
        if(!is_array($requested)||count($requested)>count(self::SETTINGS))return self::error();$clean=[];
        foreach($requested as $key=>$v){
            $rule=self::SETTINGS[$key]??null;if($rule===null)return self::error();
            if($rule==='bool'){if(!is_bool($v)&&!in_array($v,[0,1],true))return self::error();$clean[$key]=$v?1:0;}
            elseif(is_string($rule[0])){if(!in_array($v,$rule,true))return self::error();$clean[$key]=$v;}
            else{if(!is_int($v)||$v<$rule[0]||$v>$rule[1])return self::error();$clean[$key]=$v;}
        }
        $after=self::simulate($current,$clean);
        foreach($clean as $key=>$v)if($after[$key]!==$v)return self::error();
        if($after['simpleResponsive']&&($after['scrollable']||$after['fixed_layout']))return self::error();
        if($after['word_wrap']&&!$after['fixed_layout'])return self::error();
        if(isset($clean['verticalScrollHeight'])&&!$after['verticalScroll'])return self::error();
        if(isset($clean['borderSpacing'])&&$after['borderCollapse']!=='separate')return self::error();
        $changed=[];foreach($clean as $key=>$v)if($current[$key]!==$v)$changed[$key]=$v;
        return [$changed,$after];
    }

    public static function snapshotMeta($meta, int $rows, int $width) {
        if(!is_array($meta)||count($meta)>$rows*$width)return null;$out=[];
        foreach($meta as $m){
            if(!is_array($m)||!is_int($m['row']??null)||!is_int($m['col']??null)||!is_string($m['className']??null)||$m['row']<0||$m['col']<0||$m['row']>=$rows||$m['col']>=$width||strlen($m['className'])>600)return null;
            $out[$m['row'].':'.$m['col']]=$m['className'];
        }
        return $out;
    }

    public static function snapshotSizes($sizes, int $count, bool $nullable) {
        if(!is_array($sizes)||count($sizes)!==$count||array_keys($sizes)!==range(0,$count-1))return null;
        foreach($sizes as $v)if(!(is_int($v)&&$v>=0&&$v<=5000)&&!($nullable&&$v===null))return null;
        return $sizes;
    }

    /** Unwraps only the colour wrapper older Tabella versions wrote around a cell: [inner HTML, ['background'=>'RRGGBB','color'=>'RRGGBB']] or null. */
    public static function legacyColors(string $html) {
        $found=[];
        while(preg_match('/^<div style="\s*((?:background-color|color)\s*:\s*#[0-9a-f]{6}\s*(?:;\s*(?:background-color|color)\s*:\s*#[0-9a-f]{6}\s*)?);?\s*">(.*)<\/div>$/is',$html,$m)){
            $depth=0;$ours=true;
            if(preg_match_all('/<(\/?)div\b[^>]*>/i',$m[2],$tags,PREG_SET_ORDER))foreach($tags as $t){$depth+=$t[1]===''?1:-1;if($depth<0){$ours=false;break;}}
            if(!$ours||$depth!==0)break;
            foreach(explode(';',$m[1]) as $declaration){
                [$property,$value]=array_map('trim',explode(':',$declaration,2));$key=strtolower($property)==='color'?'color':'background';
                if(!isset($found[$key]))$found[$key]=strtoupper(substr($value,1));
            }
            $html=$m[2];
        }
        return $found?[$html,$found]:null;
    }

    private static function tokens(string $className): array { return array_values(array_filter(preg_split('/\s+/',$className),'strlen')); }

    /** Final className per cell after native-equivalent toolbar operations. */
    public static function formats($ops, array $meta, int $rows, int $width, int $max=50) {
        if($ops===null||$ops===[])return [[],[]];
        if(!is_array($ops)||count($ops)>$max)return self::error();
        $fonts=self::fonts();$classes=[];$lines=[];$total=0;
        $allowed=['row','col','rows','cols','bold','italic','underline','align','valign','wrap','color','background','font_size','font_family','star_color'];
        foreach($ops as $op){
            if(!is_array($op)||array_diff(array_keys($op),$allowed)||!is_int($op['row']??null)||!is_int($op['col']??null))return self::error();
            $r0=$op['row'];$c0=$op['col'];$nr=$op['rows']??1;$nc=$op['cols']??1;
            if(!is_int($nr)||!is_int($nc)||$r0<0||$c0<0||$nr<1||$nc<1||$r0+$nr>$rows||$c0+$nc>$width)return self::error();
            $total+=$nr*$nc;if($total>2000)return self::error();
            $props=array_diff_key($op,['row'=>1,'col'=>1,'rows'=>1,'cols'=>1]);if(!$props)return self::error();
            foreach(['bold','italic','underline'] as $k)if(array_key_exists($k,$props)&&!is_bool($props[$k]))return self::error();
            foreach(['align','valign','wrap'] as $k)if(array_key_exists($k,$props)&&$props[$k]!==null&&!in_array($props[$k],$k==='wrap'?array_keys(self::GROUPS['wrap']):self::GROUPS[$k],true))return self::error();
            foreach(['color','background','star_color'] as $k)if(array_key_exists($k,$props)&&$props[$k]!==null&&(!is_string($props[$k])||!preg_match('/^#[0-9a-f]{6}$/iD',$props[$k])))return self::error();
            if(array_key_exists('font_size',$props)&&$props['font_size']!==null&&(!is_int($props['font_size'])||$props['font_size']<6||$props['font_size']>50))return self::error();
            if(array_key_exists('font_family',$props)&&$props['font_family']!==null&&!in_array($props['font_family'],$fonts,true))return self::error();
            for($r=$r0;$r<$r0+$nr;$r++)for($c=$c0;$c<$c0+$nc;$c++){
                $key=$r.':'.$c;$tokens=self::tokens($classes[$key]??($meta[$key]??''));
                foreach($props as $k=>$v){
                    if(in_array($k,['bold','italic','underline'],true)){$t='wpdt-'.$k;$tokens=array_values(array_diff($tokens,[$t]));if($v)$tokens[]=$t;continue;}
                    if(isset(self::GROUPS[$k])){
                        $group=$k==='wrap'?array_values(self::GROUPS['wrap']):array_map(static function($x)use($k){return 'wpdt-'.$k.'-'.$x;},self::GROUPS[$k]);
                        $tokens=array_values(array_diff($tokens,$group));
                        if($v!==null)$tokens[]=$k==='wrap'?self::GROUPS['wrap'][$v]:'wpdt-'.$k.'-'.$v;continue;
                    }
                    $prefix=self::PREFIXES[$k];
                    $tokens=array_values(array_filter($tokens,static function($t)use($prefix){return strpos($t,$prefix)!==0;}));
                    if($v===null)continue;
                    if($k==='font_size')$tokens[]=$prefix.str_pad((string)$v,6,'0',STR_PAD_LEFT);
                    elseif($k==='font_family')$tokens[]=$prefix.str_pad((string)(array_search($v,$fonts,true)+1),6,'0',STR_PAD_LEFT);
                    else $tokens[]=$prefix.strtoupper(substr($v,1));
                }
                $classes[$key]=implode(' ',$tokens);
            }
            $range=self::cellName($r0,$c0).($nr*$nc>1?'–'.self::cellName($r0+$nr-1,$c0+$nc-1):'');
            $parts=[];foreach($props as $k=>$v)$parts[]=str_replace('_',' ',$k).': '.($v===null?__('default','wpdatatables'):(is_bool($v)?($v?__('on','wpdatatables'):__('off','wpdatatables')):$v));
            /* translators: 1: cell range such as B2–C4, 2: list of formatting changes */
            $lines[]=sprintf(__('Formatted %1$s: %2$s','wpdatatables'),$range,implode(', ',$parts));
        }
        $out=[];foreach($classes as $key=>$className){if($className===($meta[$key]??''))continue;[$r,$c]=array_map('intval',explode(':',$key));$out[]=['row'=>$r,'col'=>$c,'className'=>$className];}
        return [$out,$lines];
    }

    public static function colName(int $c): string { $s='';$c++;while($c>0){$m=($c-1)%26;$s=chr(65+$m).$s;$c=intdiv($c-$m-1,26);}return $s; }
    public static function cellName(int $r,int $c): string { return self::colName($c).($r+1); }

    private static function covers(array $m,int $r,int $c): bool { return $r>=$m['row']&&$r<$m['row']+$m['rowspan']&&$c>=$m['col']&&$c<$m['col']+$m['colspan']; }

    public static function merges($ops, array $merges, int $rows, int $width, array $data=[]) {
        if($ops===null||$ops===[])return [null,[]];
        if(!is_array($ops)||count($ops)>20)return self::error();$lines=[];
        foreach($ops as $op){
            if(!is_array($op)||!in_array($op['action']??null,['merge','unmerge'],true)||!is_int($op['row']??null)||!is_int($op['col']??null))return self::error();
            if($op['action']==='unmerge'){
                if(array_diff(array_keys($op),['action','row','col']))return self::error();$found=false;
                foreach($merges as $i=>$m)if($m['row']===$op['row']&&$m['col']===$op['col']){array_splice($merges,$i,1);$found=true;break;}
                if(!$found)return self::error();
                /* translators: %s: cell name such as B2 */
                $lines[]=sprintf(__('Unmerged %s','wpdatatables'),self::cellName($op['row'],$op['col']));continue;
            }
            if(array_diff(array_keys($op),['action','row','col','rowspan','colspan'])||!is_int($op['rowspan']??null)||!is_int($op['colspan']??null))return self::error();
            $n=['row'=>$op['row'],'col'=>$op['col'],'rowspan'=>$op['rowspan'],'colspan'=>$op['colspan']];
            if($n['row']<0||$n['col']<0||$n['rowspan']<1||$n['colspan']<1||$n['rowspan']*$n['colspan']<2||$n['row']+$n['rowspan']>$rows||$n['col']+$n['colspan']>$width)return self::error();
            foreach($merges as $m)if($n['row']<$m['row']+$m['rowspan']&&$m['row']<$n['row']+$n['rowspan']&&$n['col']<$m['col']+$m['colspan']&&$m['col']<$n['col']+$n['colspan'])return self::error();
            $merges[]=$n;$cleared=false;
            for($r=$n['row'];$r<$n['row']+$n['rowspan'];$r++)for($c=$n['col'];$c<$n['col']+$n['colspan'];$c++)if(($r!==$n['row']||$c!==$n['col'])&&trim(wp_strip_all_tags($data[$r][$c]??''))!=='')$cleared=true;
            /* translators: 1: first cell, 2: last cell */
            $line=sprintf(__('Merged %1$s–%2$s','wpdatatables'),self::cellName($n['row'],$n['col']),self::cellName($n['row']+$n['rowspan']-1,$n['col']+$n['colspan']-1));
            $lines[]=$cleared?$line.' '.__('(native merge clears the covered cells; Undo restores them)','wpdatatables'):$line;
        }
        return [$merges,$lines];
    }

    public static function coveredBy(array $merges,int $r,int $c): bool { foreach($merges as $m)if(self::covers($m,$r,$c)&&($r!==$m['row']||$c!==$m['col']))return true;return false; }

    public static function sizes($ops, int $rows, int $width) {
        if($ops===null||$ops===[])return [[],[],[]];
        if(!is_array($ops)||count($ops)>100)return self::error();$cols=[];$heights=[];$lines=[];
        foreach($ops as $op){
            if(!is_array($op))return self::error();
            if(isset($op['col'])){if(array_diff(array_keys($op),['col','width'])||!is_int($op['col'])||$op['col']<0||$op['col']>=$width||!is_int($op['width']??null)||$op['width']<20||$op['width']>1000||isset($cols[$op['col']]))return self::error();$cols[$op['col']]=$op['width'];
                /* translators: 1: column letter, 2: width in pixels */
                $lines[]=sprintf(__('Column %1$s width: %2$dpx','wpdatatables'),self::colName($op['col']),$op['width']);continue;}
            if(array_diff(array_keys($op),['row','height'])||!is_int($op['row']??null)||$op['row']<0||$op['row']>=$rows||!is_int($op['height']??null)||$op['height']<15||$op['height']>500||isset($heights[$op['row']]))return self::error();$heights[$op['row']]=$op['height'];
            /* translators: 1: row number, 2: height in pixels */
            $lines[]=sprintf(__('Row %1$d height: %2$dpx','wpdatatables'),$op['row']+1,$op['height']);
        }
        return [$cols,$heights,$lines];
    }

    private static function mergeName(array $m): string { return self::cellName($m['row'],$m['col']).'–'.self::cellName($m['row']+$m['rowspan']-1,$m['col']+$m['colspan']-1); }

    /** Merged cells after one structure op; live-simple.js mirrors this. A move may not split a merge. */
    private static function shiftMerges(array $merges, string $op, int $i, int $n, int $to, int $count) {
        [$pos,$span]=strpos($op,'_row')!==false?['row','rowspan']:['col','colspan'];$out=[];$new=[];
        if(strpos($op,'move')===0){$order=range(0,$count-1);$cut=array_splice($order,$i,$n);array_splice($order,$to,0,$cut);$new=array_flip($order);}
        foreach($merges as $m){
            $a=$m[$pos];$b=$a+$m[$span];
            if(strpos($op,'insert')===0){if($a>=$i)$m[$pos]+=$n;elseif($b>$i)$m[$span]+=$n;}
            elseif(strpos($op,'remove')===0){
                $m[$span]-=max(0,min($b,$i+$n)-max($a,$i));$m[$pos]=$a-max(0,min($a,$i+$n)-$i);
                if($m[$span]<1||$m['rowspan']*$m['colspan']<2)continue;
            }else{
                for($k=$a+1;$k<$b;$k++)if($new[$k]!==$new[$k-1]+1){
                    /* translators: %s: merged cell range such as B2–C3 */
                    return new \WP_Error('tabella_live_simple_merge',sprintf(__('That move would split the merged cells %s. Nothing was changed. Unmerge them first or move the whole merged block.','wpdatatables'),self::mergeName($m)),['status'=>400]);
                }
                $m[$pos]=$new[$a];
            }
            $out[]=$m;
        }
        return $out;
    }

    /** [ops, applied lines, merges after the ops or null when the native editor keeps them in place itself (inserts only, or no merges)]. */
    public static function structure($ops, int $rows, int $width, array $merges=[]) {
        if(!is_array($ops)||!$ops||count($ops)>10)return self::error();$lines=[];$out=[];$virtual=false;
        foreach($ops as $op){
            if(!is_array($op)||!in_array($op['op']??null,['insert_row','insert_col','remove_row','remove_col','move_row','move_col'],true)||!is_int($op['index']??null))return self::error();
            $move=strpos($op['op'],'move')===0;
            if(array_diff(array_keys($op),$move?['op','index','amount','to']:['op','index','amount']))return self::error();
            $amount=$op['amount']??1;if(!is_int($amount)||$amount<1||$amount>20)return self::error();
            $isRow=strpos($op['op'],'_row')!==false;$count=$isRow?$rows:$width;$i=$op['index'];$to=0;
            if($move){$to=$op['to']??null;if(!is_int($to)||$i<0||$i+$amount>$count||$to<0||$to+$amount>$count||$to===$i)return self::error();$virtual=true;}
            elseif(strpos($op['op'],'insert')===0){if($i<0||$i>$count)return self::error();}
            elseif($i<0||$i+$amount>$count||$amount>=$count)return self::error();
            $mergeLines=[];
            if($merges&&strpos($op['op'],'remove')===0){
                $virtual=true;
                foreach($merges as $m){
                    $left=self::shiftMerges([$m],$op['op'],$i,$amount,0,$count);$name=self::mergeName($m);
                    /* translators: %s: merged cell range such as B2–C3 */
                    if(!$left){$gone=$isRow?($m['row']>=$i&&$m['row']+$m['rowspan']<=$i+$amount):($m['col']>=$i&&$m['col']+$m['colspan']<=$i+$amount);$mergeLines[]=sprintf($gone?__('Merged cells %s were removed with them','wpdatatables'):__('Cells %s are no longer merged; their content was kept','wpdatatables'),$name);}
                    /* translators: 1: merged cell range before, 2: merged cell range after */
                    elseif($left[0]['rowspan']!==$m['rowspan']||$left[0]['colspan']!==$m['colspan'])$mergeLines[]=sprintf(__('Merged cells %1$s shrank to %2$s; their content was kept','wpdatatables'),$name,self::mergeName($left[0]));
                }
            }
            $merges=self::shiftMerges($merges,$op['op'],$i,$amount,$to,$count);if(is_wp_error($merges))return $merges;
            if(!$move)$count+=strpos($op['op'],'insert')===0?$amount:-$amount;
            if($isRow)$rows=$count;else $width=$count;
            if($rows*$width>1000||$width>100)return self::error();
            $out[]=$move?['op'=>$op['op'],'index'=>$i,'amount'=>$amount,'to'=>$to]:['op'=>$op['op'],'index'=>$i,'amount'=>$amount];
            if($move){
                $from=$isRow?(($i+1).($amount>1?'–'.($i+$amount):'')):(self::colName($i).($amount>1?'–'.self::colName($i+$amount-1):''));
                $lines[]=$isRow
                    /* translators: 1: moved row numbers, 2: new row number of the first moved row */
                    ?sprintf(__('Moved row(s) %1$s to row %2$d','wpdatatables'),$from,$to+1)
                    /* translators: 1: moved column letters, 2: new column letter of the first moved column */
                    :sprintf(__('Moved column(s) %1$s to column %2$s','wpdatatables'),$from,self::colName($to));
                continue;
            }
            $label=$isRow?(($i+1).($amount>1?'–'.($i+$amount):'')):(self::colName($i).($amount>1?'–'.self::colName($i+$amount-1):''));
            $lines[]=sprintf([
                /* translators: %s: row numbers */
                'insert_row'=>__('Inserted empty row(s) at %s','wpdatatables'),
                /* translators: %s: column letters */
                'insert_col'=>__('Inserted empty column(s) at %s','wpdatatables'),
                /* translators: %s: row numbers */
                'remove_row'=>__('Removed row(s) %s','wpdatatables'),
                /* translators: %s: column letters */
                'remove_col'=>__('Removed column(s) %s','wpdatatables'),
            ][$op['op']],$label);
            $lines=array_merge($lines,$mergeLines);
        }
        return [$out,$lines,$virtual?$merges:null];
    }

    /** Native link modal markup without the free-form button class. */
    public static function link($link, int $r, int $c) {
        if(!is_array($link)||array_diff(array_keys($link),['url','text','new_tab','nofollow','noreferrer','sponsored'])||!is_string($link['url']??null)||!is_string($link['text']??null))return self::error();
        $url=$link['url'];$text=$link['text'];
        if(strlen($url)>2000||!preg_match('#^https?://[^\s<>"\'`]+$#iD',$url)||esc_url_raw($url,['http','https'])!==$url)return self::error();
        if($text===''||strlen($text)>200||sanitize_text_field($text)!==$text)return self::error();
        $flags=[];foreach(['new_tab','nofollow','noreferrer','sponsored'] as $k){$v=$link[$k]??false;if(!is_bool($v))return self::error();$flags[$k]=$v;}
        $rel=trim(($flags['nofollow']?'nofollow ':'').($flags['noreferrer']?'noreferrer ':'').($flags['sponsored']?'sponsored':''));
        $data=['cell-id'=>$r.$c,'link-url'=>$url,'link-text'=>$text,'link-target'=>$flags['new_tab']?'true':'0','link-nofollow'=>$flags['nofollow']?'true':'0','link-noreferrer'=>$flags['noreferrer']?'true':'0','link-sponsored'=>$flags['sponsored']?'true':'0','link-btn-status'=>'0','link-btn-class'=>'','link-content'=>'wpdt-link-content'];
        $html='<a class="wpdt-link-content" href="'.esc_attr($url).'" rel="'.esc_attr($rel).'" target="'.($flags['new_tab']?'_blank':'_self').'"';
        foreach($data as $k=>$v)$html.=' data-'.$k.'="'.esc_attr($v).'"';
        return $html.'>'.esc_html($text).'</a>';
    }

    /** Native star rating modal markup. */
    public static function star($star, int $r, int $c) {
        if(!is_array($star)||array_diff(array_keys($star),['rating','max','show_number','color']))return self::error();
        $max=$star['max']??5;$rating=$star['rating']??null;$show=$star['show_number']??false;$color=$star['color']??'';
        if(!is_int($max)||$max<1||$max>10||!(is_int($rating)||is_float($rating))||$rating<0||$rating>$max||fmod($rating*2,1)!==0.0||!is_bool($show))return self::error();
        if($color!==''&&(!is_string($color)||!preg_match('/^#[0-9a-f]{6}$/iD',$color)))return self::error();
        $rating=floor($rating)==$rating?(int)$rating:(float)$rating;$whole=(int)floor($rating);
        $html='<span data-content="wpdt-star-rating" data-cell-id="'.self::colName($c).$r.'" data-star-num="'.$max.'" data-star-rating="'.$rating.'" data-star-color="'.esc_attr(strtoupper($color)).'" data-star-show-number="'.($show?'true':'false').'"><div class="rating">';
        for($i=0;$i<$max;$i++)$html.=$i<$whole?'<span class="full rated"></span>':(is_float($rating)&&$i===$whole?'<span class="half half-reflect"></span>':'<span class="full"></span>');
        $html.='</div>'.($show?'<div class="rateNum">'.$rating.'/'.$max.'</div>':'').'</span>';
        return $html;
    }

    public static function settingLines(array $changed): array {
        $labels=[
            'show_title'=>__('Show title','wpdatatables'),'show_table_description'=>__('Show description','wpdatatables'),'simpleHeader'=>__('First row as header','wpdatatables'),
            'stripeTable'=>__('Stripe rows','wpdatatables'),'removeBorders'=>__('Remove borders','wpdatatables'),'cellPadding'=>__('Cell padding','wpdatatables'),
            'borderCollapse'=>__('Border collapse','wpdatatables'),'borderSpacing'=>__('Border spacing','wpdatatables'),'simpleResponsive'=>__('Responsive (stacked) layout','wpdatatables'),
            'scrollable'=>__('Horizontal scroll','wpdatatables'),'fixed_layout'=>__('Limit table width','wpdatatables'),'word_wrap'=>__('Word wrap','wpdatatables'),
            'verticalScroll'=>__('Vertical scroll','wpdatatables'),'verticalScrollHeight'=>__('Vertical scroll height','wpdatatables'),
        ];$lines=[];
        foreach($changed as $k=>$v)$lines[]=$labels[$k].': '.(self::SETTINGS[$k]==='bool'?($v?__('on','wpdatatables'):__('off','wpdatatables')):$v);
        return $lines;
    }
}
