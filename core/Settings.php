<?php
declare(strict_types=1);
namespace mara\core;

use mara\database\Database;
use mara\core\App;
use mara\core\Template;

final class Settings
  {
    private string $table = 'settings';
    private \mysqli $DB;
/**
 * Construct
 * @access public
 * @return void
 */
    public function __construct()
      {
        $this->DB = Database::getInstance()->getConnection();
      }
/**
 * Get values by group
 * @access public
 * @param string $group
 * @return array
 */
    public function values(string $group): array
      {
        $stmt = $this->DB->prepare(
            "SELECT datakey, datavalue
             FROM {$this->table}
             WHERE type = ?"
        );
        $stmt->bind_param('s', $group);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) 
          {
            $data[$row['datakey']] = $row['datavalue'];
          }
        return $data;
      }
/**
 * Get value by key
 * @access public
 * @param string $group
 * @param string $key
 * @return string
 */
    public function getValue(string $group, string $key): ?string
      {
        $stmt = $this->DB->prepare(
            "SELECT datavalue
             FROM {$this->table}
             WHERE type = ? AND datakey = ?
             LIMIT 1"
        );
        $stmt->bind_param('ss', $group, $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row['datavalue'] ?? null;
      }
/**
 * Set one setting
 * @access public
 * @param string $group
 * @param string $key
 * @param string $value
 * @return bool
 */
    public function setValue(string $group, string $key, string $value): bool 
      {
        $stmt = $this->DB->prepare(
            "UPDATE {$this->table}
             SET datavalue = ?
             WHERE type = ? AND datakey = ?"
        );
        $stmt->bind_param('sss', $value, $group, $key);
        return $stmt->execute();
      }
    public function saveExternalApi(array $values): void
    {
        $current=$this->values('openai');
        $key=$values['api_key'] ?? '';
        if(!is_string($key))throw new \InvalidArgumentException('Invalid API key.');
        if($key==='')$key=($values['clear_key'] ?? '')==='1'?'':($current['api_key'] ?? '');
        $config=\mara\core\provider\OpenAICompatibleProvider::validateConfig([
            'url'=>$values['url'] ?? '', 'api_key'=>$key, 'timeout'=>$values['timeout'] ?? 180,
        ]);
        $this->saveGroupValues('openai',array_map('strval',$config));
    }

    public function saveImageApi(array $values): array
    {
        $current=$this->values('image_api');
        $key=$values['api_key']??'';
        if(!is_string($key))throw new \mara\core\integration\ExternalImageException('CONFIG',400);
        if($key==='')$key=($values['clear_key']??false)===true?'':($current['api_key']??'');
        $values['api_key']=$key;
        $config=\mara\core\integration\ExternalImageSettings::validate($values);
        $this->saveGroupValues('image_api',array_map('strval',$config));
        $this->saveGroupValues('system',['image_backend'=>'external']);
        return \mara\core\integration\ExternalImageSettings::forEditor($config);
    }

    public function saveReaderValues(array $values): void
    {
        $this->saveGroupValues('reader', $values);
    }

    public function saveSystemMemoryValues(array $values): void
    {
        $this->saveGroupValues('system', $values);
    }

    public function saveImageTimeout(string $backend, int $timeout): void
    {
        $key = \mara\core\integration\ImageRuntimeSettings::timeoutKey($backend);
        $value = \mara\core\integration\ImageRuntimeSettings::validateTimeout($timeout);
        $this->saveGroupValues('system', [$key => (string)$value]);
    }

    private function saveGroupValues(string $group, array $values): void
    {
        $this->DB->begin_transaction();
        try {
            $rows = $this->DB->execute_query('SELECT datakey FROM settings WHERE type = ? FOR UPDATE', [$group]);
            $existing = array_column($rows->fetch_all(MYSQLI_ASSOC), 'datakey');
            foreach ($values as $key => $value) {
                if (in_array($key, $existing, true)) {
                    if (!$this->setValue($group, $key, (string)$value)) {
                        throw new \RuntimeException('Could not update setting.');
                    }
                } else {
                    $stmt = $this->DB->prepare("INSERT INTO settings (type, datakey, datavalue) VALUES (?, ?, ?)");
                    $value = (string)$value;
                    $stmt->bind_param('sss', $group, $key, $value);
                    if (!$stmt->execute()) {
                        throw new \RuntimeException('Could not insert setting.');
                    }
                    $stmt->close();
                }
            }
            $this->DB->commit();
        } catch (\Throwable $error) {
            $this->DB->rollback();
            throw $error;
        }
    }

/**
 * Render languages to select
 * @access public
 * @param string $selected
 * @return string
 */
    public function getLanguages(string $selected): string 
      {
        $html      = '';
        $languages = explode(",", App::get('system.languages', 'HU'));
        foreach ($languages as $language) 
          {
            if ($selected == $language) {$data['selected'] = ' selected';} else {$data['selected'] = '';} 
            $data['value'] = $language;
            $data['title'] = LANG[$language];
            $T    = new Template(DIR_TPL.'/option.tpl.php', $data);
            $html.= $T->fetch();
          }
        return $html;  
      }
/**
 * Render providers to select
 * @access public
 * @param string $selected
 * @return string
 */
    public function getProviders(string $selected): string 
      {
        $html      = '';
        $providers = array_intersect($this->getProviderNames(), \mara\core\provider\OpenAICompatibleProvider::supported());
        foreach ($providers as $provider) 
          {
            if ($selected == $provider) {$data['selected'] = ' selected';} else {$data['selected'] = '';} 
            $data['value'] = $provider;
            $data['title'] = $provider === 'openai' ? LANG['EXTERNAL_PROVIDER'] : $provider;
            $T    = new Template(DIR_TPL.'/option.tpl.php', $data);
            $html.= $T->fetch();
          }
        return $html;  
      } 
/**
 * Get all provider name
 * @access public
 * @return array
 */
    public function getProviderNames(): array
      {
        $providers = App::get('system.providers', '');
        $providers = is_string($providers) ? $providers.',openai' : 'openai';
        if (!is_string($providers) || trim($providers) === '') 
          {
            return [];
          }
        return array_values(array_unique(array_filter(
            array_map('trim', explode(',', $providers))
        )));
      }      
}
?>