<?php
declare(strict_types=1);
namespace mara\core\integration;

/** Stored ZIP archive without a php-zip dependency. Every name is scoped to one user's gallery. */
final class ImageArchive
{
    public static function create(string $directory,array $names)
    {
        if(!array_is_list($names)||count($names)<1||count($names)>100||is_link($directory))throw new \InvalidArgumentException();
        $root=realpath($directory);if($root===false)throw new \InvalidArgumentException();
        $names=array_values(array_unique($names,SORT_REGULAR));$files=[];$total=0;
        foreach($names as $name){
            if(!is_string($name)||!preg_match('/^gen_\d{8}_\d{6}_[a-f0-9]{16}\.(png|jpg|webp)$/D',$name))throw new \InvalidArgumentException();
            $path=$root.'/'.$name;$real=realpath($path);
            if(is_link($path)||$real===false||dirname($real)!==$root||!is_file($real))throw new \InvalidArgumentException();
            $total+=filesize($real);if($total>512*1024*1024)throw new \LengthException();
            $files[$name]=$real;
        }
        $out=tmpfile();if(!$out)throw new \RuntimeException('Cannot create archive.');
        try {
            $central='';$total=0;
            foreach($files as $name=>$path){
                $input=fopen($path,'rb');if(!$input)throw new \RuntimeException('Gallery image unavailable.');
                try {
                    $offset=ftell($out);$hash=hash_init('crc32b');$size=0;
                    self::write($out,pack('VvvvvvVVVvv',0x04034b50,20,8,0,0,33,0,0,0,strlen($name),0).$name);
                    while(!feof($input)){
                        $chunk=fread($input,1048576);if($chunk===false)throw new \RuntimeException('Cannot read image.');
                        $size+=strlen($chunk);$total+=strlen($chunk);if($total>512*1024*1024)throw new \LengthException();
                        hash_update($hash,$chunk);self::write($out,$chunk);
                    }
                    $crc=(int)hexdec(hash_final($hash));
                    self::write($out,pack('VVVV',0x08074b50,$crc,$size,$size));
                    $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,8,0,0,33,$crc,$size,$size,strlen($name),0,0,0,0,0,$offset).$name;
                } finally {fclose($input);}
            }
            $offset=ftell($out);self::write($out,$central);
            self::write($out,pack('VvvvvVVv',0x06054b50,0,0,count($files),count($files),strlen($central),$offset,0));
            rewind($out);return $out;
        } catch(\Throwable $error){fclose($out);throw $error;}
    }
    private static function write($stream,string $bytes): void
    {
        $offset=0;while($offset<strlen($bytes)){
            $n=fwrite($stream,substr($bytes,$offset));if(!$n)throw new \RuntimeException('Cannot write archive.');$offset+=$n;
        }
    }
}
