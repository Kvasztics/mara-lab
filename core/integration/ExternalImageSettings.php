<?php
declare(strict_types=1);
namespace mara\core\integration;

use mara\core\Settings;

final class ExternalImageSettings
{
    public static function read(): array
    {
        return self::validate((new Settings())->values('image_api'));
    }

    public static function validate(array $values): array
    {
        $profile = $values['profile'] ?? 'venice';
        $url = $values['url'] ?? 'https://api.venice.ai/api/v1';
        $key = $values['api_key'] ?? '';
        if (!is_string($url) || !is_string($key) || !in_array($profile, ['openai','venice'], true)) {
            throw new ExternalImageException('CONFIG', 400);
        }
        $url = rtrim(trim($url), '/');
        $parts = parse_url($url);
        if (strlen($url)>2048 || !filter_var($url,FILTER_VALIDATE_URL) || !$parts ||
            !in_array($parts['scheme']??'', ['https','http'],true) ||
            (($parts['scheme']??'')==='http' && !in_array($parts['host']??'', ['127.0.0.1','localhost','[::1]'],true)) ||
            isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || str_contains($url,'\\') ||
            strlen($key)>4096 || preg_match('/[\x00-\x20\x7f]/',$key)) {
            throw new ExternalImageException('CONFIG',400);
        }
        $timeout=filter_var($values['timeout']??300,FILTER_VALIDATE_INT,['options'=>['min_range'=>30,'max_range'=>1800]]);
        if($timeout===false)throw new ExternalImageException('CONFIG',400);
        $toolModel=$values['tool_model']??'';
        if(!is_string($toolModel)||strlen($toolModel)>256||preg_match('/[\x00-\x1f\x7f]/',$toolModel))throw new ExternalImageException('CONFIG',400);
        return ['profile'=>$profile,'url'=>$url,'api_key'=>$key,'timeout'=>$timeout,'tool_model'=>trim($toolModel)];
    }

    public static function forEditor(array $config): array
    {
        $config=self::validate($config);
        $config['key_configured']=$config['api_key']!=='';
        unset($config['api_key']);
        return $config;
    }
}
