<?php
namespace WPDataTables\Services\Tabella;
defined('ABSPATH') or die('Access denied.');

/** Deterministic metadata ranking; no model, embedding index or table rows. */
final class MetadataMatcher
{
    private static function normalize(string $text): string {
        $text=remove_accents(wp_strip_all_tags($text));
        $text=function_exists('mb_strtolower')?mb_strtolower($text,'UTF-8'):strtolower($text);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$text)??'');
    }
    private static function tokens(string $text): array {
        $stop=['find','the','a','an','table','tables','chart','charts','where','i','my','stored','data','of','and','their','with','for','show','me','please','about','in','on','to','is'];
        return array_values(array_diff(array_unique(explode(' ',self::normalize($text))),array_merge($stop,[''])));
    }
    private static function match(string $needle,array $words): int {
        foreach($words as $word){
            if($needle===$word)return 3;
            if(strlen($needle)>3&&rtrim($needle,'s')===rtrim($word,'s'))return 2;
            // ASCII typo distance is deliberate; avoid treating UTF-8 bytes as letters.
            if(preg_match('/^[a-z]{5,40}$/D',$needle)&&preg_match('/^[a-z]{5,40}$/D',$word)&&abs(strlen($needle)-strlen($word))<=1&&levenshtein($needle,$word)<=1)return 1;
        }
        return 0;
    }
    public static function rank(string $query,array $item,string $description=''): array {
        $query=self::normalize($query);$title=self::normalize($item['title']);
        if($query===(string)$item['id'])return ['score'=>1000,'matchedFields'=>['id']];
        if($query!==''&&$query===$title)return ['score'=>900,'matchedFields'=>['title']];
        $terms=array_slice(self::tokens($query),0,12);if(!$terms)return ['score'=>0,'matchedFields'=>[]];
        $titleWords=self::tokens($title);$descriptionWords=self::tokens($description);$score=0;$hits=0;$fields=[];
        foreach($terms as $term){$t=self::match($term,$titleWords);$d=self::match($term,$descriptionWords);if($t||$d){$hits++;$score+=max($t*4,$d*2);$fields[$t?'title':'description']=true;}}
        if($hits<count($terms)/2)return ['score'=>0,'matchedFields'=>[]];
        return ['score'=>$score+(int)(50*$hits/count($terms)),'matchedFields'=>array_keys($fields)];
    }
}
