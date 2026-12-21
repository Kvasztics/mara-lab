<?php
declare(strict_types=1);
require dirname(__DIR__).'/core/App.php';
require dirname(__DIR__).'/core/provider/ProviderInterface.php';
require dirname(__DIR__).'/core/provider/OpenAICompatibleProvider.php';
require dirname(__DIR__).'/core/provider/ProviderManager.php';
use mara\core\App;
use mara\core\provider\ProviderManager;
use mara\core\provider\ProviderInterface;
use mara\core\provider\ProviderResponse;
class ActivationProvider implements ProviderInterface {
    public int $probes=0,$stops=0,$prepares=0;
    public function prepare(array $model): bool {$this->prepares++;return true;}
    public function stop(): bool {$this->stops++;return true;}
    public function isAvailable(): bool {$this->probes++;return false;}
    public function models(): array {return [['name'=>'owner/model']];}
    public function capabilities(?string $modelId=null): array {return ['capabilities_known'=>false];}
    public function chat(array $messages,array $options=[],array $tools=[],?Closure $onText=null): ProviderResponse {throw new LogicException('Not called.');}
}
function check(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
define('PROVIDERS',['llamacpp','ollama']); // Existing ignored config.php has no openai entry.
App::init(['system'=>['providers'=>'llamacpp,ollama','multi_provider'=>'0']]);
$manager=new ProviderManager();
$remote=new ActivationProvider();$llama=new ActivationProvider();$ollama=new ActivationProvider();
(new ReflectionProperty($manager,'providers'))->setValue($manager,['openai'=>$remote,'llamacpp'=>$llama,'ollama'=>$ollama]);
check(in_array('openai',$manager->getEnabledProviders(),true),'Existing installs discover remote provider without config rewrite.');
check($manager->activate(['provider'=>'openai','basemodel'=>'owner/model']),'Remote model activates.');
check($remote->prepares===1&&$remote->probes===0&&$llama->probes===0&&$llama->stops===0&&$ollama->probes===0,'Remote activation does not stop/probe local inference services.');
check($manager->activate(['provider'=>'llamacpp','basemodel'=>'local.gguf']),'Local activation still works.');
check($remote->probes===0&&$remote->stops===0&&$ollama->probes===1,'Local activation does not probe paid API; local mutual exclusion retained.');
check($manager->getModelOptions('openai')===['owner/model'],'Remote catalogue reaches editor.');
check($manager->getModelInfo('openai','owner/model')['capabilities_known']===false,'Unknown capabilities remain explicit.');
App::init(['system'=>['providers'=>'']]);
check($manager->getEnabledProviders()===['openai'],'Remote provider works without local providers configured.');
echo "PASS OpenAI activation: legacy configuration, remote/local isolation, catalogue and unknown metadata.\n";
