<?php
declare(strict_types=1);
namespace mara\core;
use mara\database\Database;
final class ToolSettings
{
    public static function definitions(): array {
        return json_decode(file_get_contents(__DIR__.'/tools/tools.json'), true, 64, JSON_THROW_ON_ERROR)['tools'];
    }
    public static function values(int $modelId): array {
        if ($modelId <= 0) return [];
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare('SELECT tool_name, parameter_name, value FROM model_tool_settings WHERE model_id=?');
        $stmt->bind_param('i', $modelId); $stmt->execute();
        $out=[];
        foreach ($stmt->get_result() as $row) $out[$row['tool_name']][$row['parameter_name']]=json_decode($row['value'], true, 64, JSON_THROW_ON_ERROR);
        $stmt->close(); return $out;
    }
    /** Saved secrets never enter the editor HTML; only configured/not-configured state does. */
    public static function forEditor(array $values): array {
        $configured=[];
        foreach (self::definitions() as $tool) foreach ($tool['parameters'] as $p) {
            if (empty($p['secret'])) continue;
            $name=$tool['name'];$key=$p['name'];
            $configured[$name][$key]=is_string($values[$name][$key] ?? null) && $values[$name][$key]!=='';
            unset($values[$name][$key]);
        }
        return ['values'=>$values,'configured_secrets'=>$configured];
    }
    public static function validate(array $values): array {
        $out=[];
        foreach (self::definitions() as $tool) foreach ($tool['parameters'] as $p) {
            $name=$tool['name']; $key=$p['name'];
            if (!array_key_exists($key, $values[$name] ?? [])) continue;
            $v=$values[$name][$key];
            if (!empty($p['secret'])) {
                // Omitted/empty means keep; explicit null is the editor's deliberate clear action.
                if ($v===null) {$out[$name][$key]=null;continue;}
                if (!is_string($v) || strlen($v)>8000 || preg_match('/[\x00-\x1f\x7f]/',$v)) throw new \InvalidArgumentException('Invalid secret tool parameter: '.$name.'.'.$key);
                $v=trim($v);if ($v==='') continue;
            }
            $valid=match ($p['type']) {
                'boolean'=>is_bool($v), 'integer'=>is_int($v),
                'number'=>is_numeric($v) && !is_string($v) && is_finite((float)$v),
                default=>is_string($v) && strlen($v)<=8000
            };
            if (!$valid || (isset($p['min']) && ($v<$p['min'] || $v>$p['max'])) ||
                (is_array($p['input']) && !in_array($v,$p['input'],true)))
                throw new \InvalidArgumentException('Invalid tool parameter: '.$name.'.'.$key);
            $out[$name][$key]=$v;
        }
        return $out;
    }
    public static function save(int $modelId, array $values): void {
        $db=Database::getInstance()->getConnection();
        $stmt=$db->prepare('INSERT INTO model_tool_settings (model_id,tool_name,parameter_name,value) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)');
        foreach (self::validate($values) as $name=>$params) foreach ($params as $key=>$v) {
            $json=json_encode($v,JSON_THROW_ON_ERROR); $stmt->bind_param('isss',$modelId,$name,$key,$json);
            if (!$stmt->execute()) throw new \RuntimeException('Cannot save tool settings');
        }
        $stmt->close();
    }
    public static function config(string $name, array $context): array {
        $values=self::values((int)($context['model_id'] ?? 0)); $out=[];
        foreach (self::definitions() as $tool) if ($tool['name']===$name) foreach ($tool['parameters'] as $p) {
            $cursor=&$out; $parts=explode('.',$p['name']); $last=array_pop($parts);
            foreach ($parts as $part) { if (!isset($cursor[$part])) $cursor[$part]=[]; $cursor=&$cursor[$part]; }
            $cursor[$last]=$values[$name][$p['name']] ?? $p['value']; unset($cursor);
        }
        if ($name==='generate_image') { $out['save_path']=DIR_ROOT.'/public/genimages'; $out['public_path']='/genimages'; }
        return $out;
    }
}
