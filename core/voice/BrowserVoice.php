<?php
declare(strict_types=1);
namespace mara\core\voice;

/** A browser voice is a client-side preference, never a server executable. */
final class BrowserVoice
{
    public static function parameters(mixed $value): array
    {
        if (is_string($value)) $value=json_decode($value,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($value)) throw new \InvalidArgumentException('Invalid browser voice parameters.');
        $out=[];
        foreach (['voice_uri'=>512,'voice_name'=>256,'language'=>64] as $key=>$limit) {
            $item=$value[$key]??($key==='language'?'hu-HU':'');
            if (!is_string($item)||!preg_match('//u',$item)||mb_strlen($item,'UTF-8')>$limit||preg_match('/\p{C}/u',$item)) throw new \InvalidArgumentException('Invalid browser voice field.');
            $out[$key]=trim($item);
        }
        if (!preg_match('/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*$/D',$out['language'])) throw new \InvalidArgumentException('Invalid voice language.');
        foreach (['rate'=>[0.5,2.0],'pitch'=>[0.0,2.0],'volume'=>[0.0,1.0]] as $key=>[$min,$max]) {
            $item=$value[$key]??1.0;
            if ((!is_int($item)&&!is_float($item)&&!is_string($item))||!is_numeric($item)||!is_finite((float)$item)||(float)$item<$min||(float)$item>$max) throw new \InvalidArgumentException('Invalid browser voice range.');
            $out[$key]=(float)$item;
        }
        return $out;
    }
}
