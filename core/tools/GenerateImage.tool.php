<?php
declare(strict_types=1);

namespace mara\core\tools;

use mara\core\User;

/*------------------------------------------------------------------------------
** File:        GenerateImage.tool.php
** Class:       GenerateImage
** Description: Image generation tool
** Version:     1.0
** Updated:     2026-09-30
** Author:      Soós Tamás
** Homepage:    www.digiwood.hu
**------------------------------------------------------------------------------
** COPYRIGHT (c) 2014 - 2026 SOOS TAMAS
**------------------------------------------------------------------------------*/

class GenerateImage implements ToolInterface
{

/**
 * Get tool name
 *
 * @access public
 * @return string
 */
public function name(): string
  {
    return 'generate_image';
  }


/**
 * Get provider tool definition
 *
 * @access public
 * @return array
 */
public function definition(): array
  {
    return [
      'type' => 'function',
      'function' => [
        'name' => $this->name(),
        'description' =>
            'Generate an artistic image using the image generation backend. '
            . 'For precise measured CAD drawings or DXF plans use create_cad when available instead. '
            . 'If the user asks you to create, generate, draw, make, or produce an image, '
            . 'you MUST call this tool. '
            . 'The prompt passed to this tool MUST ALWAYS be written in English, '
            . 'regardless of the language used by the user. '
            . 'Translate the user request into a detailed English image-generation prompt before calling the tool. '
            . 'Never invent, guess, simulate, or write a generated image URL yourself. '
            . 'Only use the image URL returned by this tool.',
        'parameters' => [
          'type' => 'object',
          'properties' => [
            'prompt' => [
              'type' => 'string',
              'description' =>
                  'A detailed image-generation prompt written ONLY in English. '
                  . 'Never pass Hungarian or any other language in this parameter.'
            ]
          ],
          'required' => ['prompt']
        ]
      ]
    ];
  }


/**
 * Get human readable tool status
 *
 * @access public
 * @return string
 */
public function status(): string
  {
    return LANG['STATUS_GENIMAGE'];
  }


/**
 * Execute tool
 *
 * @access public
 * @param array $args
 * @param array $context
 * @return mixed
 */
public function execute(
    array $args,
    array $context = []
): mixed
  {
    $prompt = trim((string)($args['prompt'] ?? ''));

    if ($prompt === '') {
        throw new \RuntimeException('Missing image prompt.');
    }

    $userId = User::id();
    if ($userId <= 0) {
        throw new \RuntimeException(LANG['IMG_ERROR_CSRF']);
    }
    $userDirectory = '/user_' . $userId;

    $config = \mara\core\ToolSettings::config('generate_image', $context);

    $backend = trim((string)\mara\core\App::get(
        'system.image_backend',
        ''
    ));

    if ($backend === 'external') {
        $external=\mara\core\integration\ExternalImageSettings::read();
        if($external['tool_model']==='')throw new \mara\core\integration\ExternalImageException('TOOL_MODEL',400);
        return (new \mara\core\integration\ExternalImageApi($external))->generate(
            ['model'=>$external['tool_model'],'prompt'=>$prompt,'mode'=>'txt2img','image_count'=>1],
            DIR_ROOT.'/public/genimages/user_'.$userId,'/genimages/user_'.$userId,
            $userId,bin2hex(random_bytes(16))
        );
    }

    $profile = $config['backends'][$backend] ?? null;

    if (!is_array($profile) || !is_array($profile['request'] ?? null)) {
        throw new \RuntimeException(
            'Image backend is not configured: ' . $backend
        );
    }

    $timeout = max(1, (int)($profile['timeout'] ?? 600));
    $fallback = trim((string)\mara\core\App::get('system.external_image_gen', ''));
    @set_time_limit(max($timeout, $fallback !== '' ? 100 : 0) + 30);

    $generator = new \mara\core\integration\ImageGenerator();

    return $generator->generate(
        $backend,
        $prompt,
        $profile['request'],
        $config['save_path'] . $userDirectory,
        $config['public_path'] . $userDirectory,
        $timeout,
        userId: $userId,
        fallbackUrlTemplate: $fallback
    );
  }

}

return new GenerateImage();
?>
