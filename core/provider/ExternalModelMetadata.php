<?php
declare(strict_types=1);
namespace mara\core\provider;

/** Documented catalogue fields only. Missing does not mean unsupported. */
final class ExternalModelMetadata
{
    public static function normalize(array $row): array
    {
        $spec = is_array($row['model_spec'] ?? null) ? $row['model_spec'] : [];
        $caps = is_array($spec['capabilities'] ?? null) ? $spec['capabilities'] : [];
        $features = is_array($row['features'] ?? null) ? $row['features'] : [];
        $out = ['context'=>0, 'size'=>'', 'quantization'=>'', 'capabilities_known'=>false];
        foreach (['vision'=>['supportsVision','image_input'], 'video'=>['supportsVideoInput','video_input'],
            'audio'=>['supportsAudioInput','audio_input'], 'tools'=>['supportsFunctionCalling','tool_use'],
            'thinking'=>['supportsReasoning','reasoning'], 'provider_web_search'=>['supportsWebSearch','web_search'],
            'structured_output'=>['supportsResponseSchema','structured_output']] as $name=>[$venice,$featherless]) {
            $value = $caps[$venice] ?? $features[$featherless] ?? null;
            if ($name === 'vision' && !is_bool($value)) $value = $row['vision_supported'] ?? null;
            if (is_bool($value)) { $out[$name] = $value; $out['capabilities_known'] = true; }
        }
        foreach (['context'=>[$spec['availableContextTokens'] ?? null, $row['context_length'] ?? null],
            'max_output'=>[$row['max_completion_tokens'] ?? null],
            'parameters'=>[$row['parameter_size'] ?? null], 'active_parameters'=>[$row['active_parameters'] ?? null]] as $key=>$values) {
            foreach ($values as $value) {
                if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (float)$value > 0 && (float)$value < PHP_INT_MAX) {
                    $out[$key] = (int)$value; break;
                }
            }
        }
        if (isset($out['parameters'])) $out['size'] = rtrim(rtrim(number_format($out['parameters']/1e9, 2, '.', ''), '0'), '.').'B';
        foreach (['display_name'=>$spec['name'] ?? null, 'description'=>$spec['description'] ?? null,
            'quantization'=>$caps['quantization'] ?? null, 'owned_by'=>$row['owned_by'] ?? null,
            'model_class'=>$row['model_class'] ?? null, 'privacy'=>$spec['privacy'] ?? null,
            'status'=>$row['status'] ?? null, 'availability'=>$row['availability']['tier'] ?? null,
            'license'=>$row['license'] ?? null] as $key=>$value) {
            if (is_string($value) && preg_match('//u', $value)) $out[$key] = mb_substr($value, 0, $key==='description' ? 2000 : 256, 'UTF-8');
        }
        foreach (['available_on_current_plan'=>$row['available_on_current_plan'] ?? null,
            'gated'=>$row['is_gated'] ?? null, 'offline'=>$spec['offline'] ?? null] as $key=>$value) {
            if (is_bool($value)) $out[$key] = $value;
        }
        $pricing = is_array($spec['pricing'] ?? null) ? $spec['pricing'] : (is_array($row['pricing'] ?? null) ? $row['pricing'] : []);
        foreach (['input'=>'prompt', 'output'=>'completion'] as $kind=>$perToken) {
            $price = $spec !== [] ? ($pricing[$kind]['usd'] ?? null) : ($pricing[$kind] ?? null);
            if ($price === null && $spec === [] && is_numeric($pricing[$perToken] ?? null)) $price = (float)$pricing[$perToken]*1000000;
            if (is_numeric($price) && is_finite((float)$price) && (float)$price >= 0) $out[$kind.'_usd_per_million'] = (float)$price;
        }
        return $out;
    }
}
