<?php
declare(strict_types=1);
namespace mara\core;

/** Raster-only uploads into the existing shared portrait gallery. */
final class ModelPortrait
{
    public static function upload(array $file, int $user): array
    {
        $path=$file['tmp_name']??null;
        if ($user<1 || ($file['error']??null)!==UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
        }
        $size=filesize($path);
        if ($size===false || $size<1 || $size>10*1048576) throw new \RuntimeException(LANG['MODEL_PORTRAIT_LIMIT']);
        $bytes=file_get_contents($path);
        if ($bytes===false) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
        try { \mara\core\integration\ImageInput::normalize(base64_encode($bytes)); }
        catch (\Throwable) { throw new \RuntimeException(LANG['MODEL_PORTRAIT_LIMIT']); }
        $info=getimagesizefromstring($bytes);
        $extension=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$info['mime']];
        $dir=DIR_ROOT.'/public/assets/img/models';
        if (is_link($dir) || !is_dir($dir) || !is_writable($dir) || is_link($dir.'/.upload.lock')) {
            throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
        }
        $lock=@fopen($dir.'/.upload.lock','c+b');
        if (!$lock || !flock($lock,LOCK_EX)) {
            if (is_resource($lock)) fclose($lock);
            throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
        }
        $temp=null;
        try {
            chmod($dir.'/.upload.lock',0600);
            $files=glob($dir.'/portrait_'.$user.'_*.*')?:[];$used=0;
            foreach ($files as $old) { if (is_link($old)) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);$used+=filesize($old); }
            if (count($files)>=1000 || $used+strlen($bytes)>256*1048576) throw new \RuntimeException(LANG['MODEL_PORTRAIT_QUOTA']);
            $filename='portrait_'.$user.'_'.bin2hex(random_bytes(16)).'.'.$extension;
            $temp=$dir.'/.upload-'.bin2hex(random_bytes(16));
            $handle=@fopen($temp,'x+b');
            if (!$handle) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
            try {
                chmod($temp,0600);$offset=0;
                while ($offset<strlen($bytes)) {
                    $written=fwrite($handle,substr($bytes,$offset));
                    if ($written===false || $written===0) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
                    $offset+=$written;
                }
                if (!fflush($handle)) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
            } finally { fclose($handle); }
            if (!chmod($temp,0644) || !rename($temp,$dir.'/'.$filename)) throw new \RuntimeException(LANG['MODEL_PORTRAIT_ERROR']);
            $temp=null;
            return ['filename'=>$filename,'url'=>DIR_HOST.'/assets/img/models/'.$filename];
        } finally {
            if ($temp!==null && is_file($temp)) @unlink($temp);
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
