<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Validates a review against the same native parser used by the importer. No persistence. */
final class SourceMapping
{
    public static function inspect(string $path,$mapping=null,bool $validateImport=false) {
        $dummy=(object)['connection'=>''];$parser=new \wpDataTableSourceFile($path,$dummy,null,null,null);
        $parser->getTableTypeFromFile();$parser->prepareHeadingsArray();
        $headers=$parser->getHeadingsArray();$original=$parser->getColumnOrigHeaders();
        $validate=$mapping!==null||$validateImport;
        $data=$validate?$parser->getObjWorksheet()->rangeToArray('A2:'.$parser->getHighestColumn().$parser->getHighestRow(),null,true,true,true):[];
        // Match the native importer's inference, then check its inferred storage type over every row.
        $detected=$validate?\WDTTools::detectColumnDataTypes($parser->getNamedDataArray(),$original):[];
        $error=static function($message){return new \WP_Error('tabella_mapping',$message,['status'=>400]);};
        if(count($headers)>100||!$headers)return $error(__('Use a source with 1–100 named columns.','wpdatatables'));
        if($mapping!==null&&(!is_array($mapping)||count($mapping)!==count($headers)||array_keys($mapping)!==range(0,count($headers)-1)))return $error(__('Review every source column before saving the mapping.','wpdatatables'));
        $result=[];$names=[];$keys=[];$index=0;$selected=0;$format=(int)(get_option('wdtNumberFormat')?:1);
        foreach($headers as $key=>$header){
            $m=$mapping===null?['label'=>(string)$header,'type'=>'auto','include'=>true]:$mapping[$index];
            if(!is_array($m)||!is_string($m['label']??null)||!is_bool($m['include']??null)||!in_array($m['type']??'', ['auto','string','int','float'],true))return $error(__('Choose a label, inclusion and supported type for each column.','wpdatatables'));
            $label=sanitize_text_field($m['label']);
            if($label===''||strlen($label)>100)return $error(__('Column labels must contain 1–100 bytes of text.','wpdatatables'));
            if($m['include']){
                ++$selected;$name=strtolower($label);if(isset($names[$name]))return $error(__('Included column labels must be unique.','wpdatatables'));$names[$name]=true;
                // Removing an earlier colliding header can otherwise alter native source-to-database mapping.
                $generated=\WDTTools::generateMySQLColumnName($header,$keys);$keys[]=$generated;
                if($mapping!==null&&$generated!==($original[$key]??''))return $error(__('These source headers become ambiguous when columns are omitted. Keep them or rename them in the file.','wpdatatables'));
                $type=$m['type']==='auto'?($detected[$original[$key]]??'string'):$m['type'];
                if($validate&&!in_array($type,['string','email','link','select','int','float','date','datetime','time'],true))return $error(sprintf(__('Column “%s” has an automatically detected type that this import review cannot validate. Choose text in column choices or use the existing importer to configure its type. Nothing was created.','wpdatatables'),$label));
                if($validate)foreach($data as $r=>$row){
                    $raw=$row[$key]??'';$value=trim((string)$raw);
                    // Native insertion keeps raw text, including whitespace outside the sample.
                    if(in_array($type,['date','datetime','time'],true)) {
                        if($raw===null||$value==='')continue;
                        // Use the same cell metadata and conversion as the native importer.
                        $cell=$parser->getObjWorksheet()->getCell($key.$r);
                        $excelDate= !($parser->getObjReader() instanceof \WPDT\PhpOffice\PhpSpreadsheet\Reader\Csv)
                            && \WPDT\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell);
                        if($excelDate) {
                            $serial=$cell->getValue();
                            $timestamp=is_numeric($serial)&&is_finite((float)$serial)
                                ? \WPDT\PhpOffice\PhpSpreadsheet\Shared\Date::excelToTimestamp($serial) : false;
                        } else {
                            $dateFormat=get_option('wdtDateFormat')?:'d/m/Y';
                            $timeFormat=get_option('wdtTimeFormat')?:'H:i:s';
                            $inputFormat=$type==='date'?$dateFormat:($type==='time'?$timeFormat:$dateFormat.' '.$timeFormat);
                            $timestamp=\WDTTools::wdtConvertStringToUnixTimestamp($raw,$inputFormat);
                        }
                        $valid=is_int($timestamp)&&($type==='time'||((int)gmdate('Y',$timestamp)>=1000&&(int)gmdate('Y',$timestamp)<=9999));
                    }
                    elseif(!in_array($type,['int','float'],true)){$valid=strlen((string)$raw)<=255;}
                    else {
                        if($value==='')continue;
                        if($type==='int'){$valid=preg_match('/^-?(?:0|[1-9]\d{0,8})$/D',$value);}
                        else {$valid=preg_match($format===1&&is_string($raw)?'/^-?(?:0|[1-9]\d{0,7})(?:,\d{1,2})?$/D':'/^-?(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?$/D',$value);}
                    }
                    if(!$valid)return $error(sprintf(__('Column “%1$s” has a value at source row %2$d that does not fit its import type, storage size or current number format. Choose text for mixed values, shorten oversized text, or use the existing importer to configure its storage. Nothing was created.','wpdatatables'),$label,(int)$r));
                }
            }
            $result[]=['source'=>(string)$header,'label'=>$label,'type'=>$m['type'],'include'=>$m['include']];++$index;
        }
        if(!$selected)return $error(__('Include at least one column.','wpdatatables'));
        return $result;
    }
}
