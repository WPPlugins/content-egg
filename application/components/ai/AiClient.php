<?php

namespace ContentEgg\application\components\ai;

use ContentEgg\application\vendor\openai\OpenAi;;

defined('\ABSPATH') || exit;

/**
 * AiClient class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */

abstract class AiClient
{
	const TIMEOUT = 180;
	const MAX_RETRIES = 0;
	const INITIAL_WAIT = 5;
	const DEBUG_CACHE_TTL = 2592000;

	protected $api_key;
	protected $model;
	protected $openrouter_models = array();
	protected $curl_info;
	protected $last_usage = array();
	protected $last_used_model;

	/**
	 * Models that are shut down or scheduled for shutdown, with the replacement
	 * the provider names for each (https://developers.openai.com/api/docs/deprecations,
	 * https://platform.claude.com/docs/en/about-claude/model-deprecations).
	 * A saved setting that still names one of them calls the replacement.
	 */
	const RETIRED_MODELS = array(
		// Shut down on Dec 11, 2026.
		'gpt-5-mini'                 => 'gpt-6.1-terra',
		'gpt-5'                      => 'gpt-6.2-sol',
		'gpt-5-pro'                  => 'gpt-6.2-sol',
		'gpt-5-nano'                 => 'gpt-6-luna',
		// Shut down on Jan 14, 2027.
		'gpt-4o'                     => 'gpt-6-luna',
		'gpt-4o-mini'                => 'gpt-6-luna',
		'gpt-4.1'                    => 'gpt-6-luna',
		'gpt-4.1-mini'               => 'gpt-6-luna',
		'gpt-4.1-nano'               => 'gpt-6-luna',
		// Shut down on Apr 1, 2027.
		'gpt-5.1'                    => 'gpt-6.2-sol',
		'gpt-5.4-nano'               => 'gpt-6-luna',
		// Already shut down.
		'gpt-4'                      => 'gpt-6.2-sol',
		'gpt-4-turbo'                => 'gpt-6.2-sol',
		'gpt-4-turbo-preview'        => 'gpt-6.2-sol',
		'gpt-4.5-preview-2025-02-27' => 'gpt-6.2-sol',
		'gpt-3.5-turbo'              => 'gpt-6.1-terra',
		// Anthropic: Claude 3 models, all shut down.
		'claude-3-7-sonnet-latest'   => 'claude-sonnet-5-5',
		'claude-3-5-sonnet-latest'   => 'claude-sonnet-5-5',
		'claude-3-5-sonnet-20240620' => 'claude-sonnet-5-5',
		'claude-3-sonnet-20240229'   => 'claude-sonnet-5-5',
		'claude-3-opus-20240229'     => 'claude-opus-5-5',
		'claude-3-5-haiku-latest'    => 'claude-haiku-5-5',
		'claude-3-haiku-20240307'    => 'claude-haiku-5-5',
	);

	public static function models()
	{
		$models = array(

			// Unified / Router
			'openrouter/auto' => array(
				'name'  => 'OpenRouter ' . __('(unified interface)', 'content-egg'),
				'class' => OpenRouterClient::class,
			),

			// OpenAI — Recommended
			'gpt-6.1-terra' => array(
				'name'  => 'OpenAI: gpt-6.1-terra ' . __('(recommended)', 'content-egg'),
				'class' => OpenAiClient::class,
			),

			// OpenAI — GPT-6 series
			'gpt-6.3-astra' => array(
				'name'  => 'OpenAI: gpt-6.3-astra',
				'class' => OpenAiClient::class,
			),
			'gpt-6.2-sol' => array(
				'name'  => 'OpenAI: gpt-6.2-sol',
				'class' => OpenAiClient::class,
			),
			'gpt-6-luna' => array(
				'name'  => 'OpenAI: gpt-6-luna',
				'class' => OpenAiClient::class,
			),

			// OpenAI — GPT-5.5 series
			'gpt-5.5' => array(
				'name'  => 'OpenAI: gpt-5.5',
				'class' => OpenAiClient::class,
			),
			'gpt-5.5-pro' => array(
				'name'  => 'OpenAI: gpt-5.5-pro',
				'class' => OpenAiClient::class,
			),

			// OpenAI — GPT-5.4 series
			'gpt-5.4' => array(
				'name'  => 'OpenAI: gpt-5.4',
				'class' => OpenAiClient::class,
			),
			'gpt-5.4-pro' => array(
				'name'  => 'OpenAI: gpt-5.4-pro',
				'class' => OpenAiClient::class,
			),
			'gpt-5.4-mini' => array(
				'name'  => 'OpenAI: gpt-5.4-mini',
				'class' => OpenAiClient::class,
			),

			// OpenAI — GPT-5.2 series
			'gpt-5.2-pro' => array(
				'name'  => 'OpenAI: gpt-5.2-pro',
				'class' => OpenAiClient::class,
			),
			'gpt-5.2' => array(
				'name'  => 'OpenAI: gpt-5.2',
				'class' => OpenAiClient::class,
			),

			// Anthropic — Recommended
			'claude-sonnet-5-5' => array(
				'name'  => 'Anthropic: claude-sonnet-5-5 ' . __('(recommended)', 'content-egg'),
				'class' => ClaudeClient::class,
			),

			// Anthropic — Current generation
			'claude-opus-5-5' => array(
				'name'  => 'Anthropic: claude-opus-5-5',
				'class' => ClaudeClient::class,
			),
			'claude-haiku-5-5' => array(
				'name'  => 'Anthropic: claude-haiku-5-5',
				'class' => ClaudeClient::class,
			),
			'claude-fable-5-2' => array(
				'name'  => 'Anthropic: claude-fable-5-2',
				'class' => ClaudeClient::class,
			),

			// Anthropic — Previous generations
			'claude-sonnet-5' => array(
				'name'  => 'Anthropic: claude-sonnet-5',
				'class' => ClaudeClient::class,
			),
			'claude-fable-5' => array(
				'name'  => 'Anthropic: claude-fable-5',
				'class' => ClaudeClient::class,
			),
			'claude-opus-4-8' => array(
				'name'  => 'Anthropic: claude-opus-4-8',
				'class' => ClaudeClient::class,
			),
			'claude-opus-4-7' => array(
				'name'  => 'Anthropic: claude-opus-4-7',
				'class' => ClaudeClient::class,
			),
			'claude-opus-4-6' => array(
				'name'  => 'Anthropic: claude-opus-4-6',
				'class' => ClaudeClient::class,
			),
			'claude-sonnet-4-6' => array(
				'name'  => 'Anthropic: claude-sonnet-4-6',
				'class' => ClaudeClient::class,
			),
			'claude-haiku-4-5' => array(
				'name'  => 'Anthropic: claude-haiku-4-5',
				'class' => ClaudeClient::class,
			),
			'claude-haiku-4-5-20251001' => array(
				'name'  => 'Anthropic: claude-haiku-4-5-20251001',
				'class' => ClaudeClient::class,
			),
		);

		$models = apply_filters('cegg_ai_models', $models);
		return $models;
	}

	abstract public function getChatUrl();
	abstract public function getPayload($prompt, $system = '', $params = array());
	abstract public function getContent($response);

	public function __construct($api_key, $model, $openrouter_models = array())
	{
		if (is_array($api_key))
			$api_key = $api_key[array_rand($api_key)];

		$this->api_key = $api_key;
		$this->model = $model;
		$this->openrouter_models = $openrouter_models;
	}

	public function getModel()
	{
		return $this->model;
	}

	public function getAiModelPrices()
	{
		return array();
	}

	public function getLastUsedModelPriceInput()
	{
		return 0;
	}

	public function getLastUsedModelPriceOutput()
	{
		return 0;
	}

	/**
	 * The model to call for a saved setting: a retired OpenAI model becomes its replacement.
	 */
	public static function resolveModel($model)
	{
		return self::RETIRED_MODELS[$model] ?? $model;
	}

	/**
	 * The API rejects a custom temperature on GPT-5 / GPT-6 and on Claude models
	 * from Opus 4.7 and Sonnet 5 on; only Claude 4.6 and Haiku 4.5 still take it.
	 */
	public static function supportsTemperature($model)
	{
		$model = (string) $model;

		if (preg_match('/^gpt-[56]/', $model))
			return false;

		if (strpos($model, 'claude-') === 0)
			return (bool) preg_match('/^claude-(opus-4-6|sonnet-4-6|haiku-4-5)/', $model);

		return true;
	}

	public static function createClient($api_key, $model, $openrouter_models = array())
	{
		$model = self::resolveModel($model);
		$models = self::models();
		if (!isset($models[$model]))
		{
			throw new \Exception('The AI model is not valid.');
		}

		$class = $models[$model]['class'];

		return new $class($api_key, $model, $openrouter_models);
	}

	public function getHeaders()
	{
		return array(
			'Content-Type: application/json',
		);
	}

	public function getLastUsage()
	{
		return $this->last_usage;
	}

	public function query($prompt, $system = '', $params = array())
	{
		return self::retry(array($this, '_query'), array($prompt, $system, $params), self::MAX_RETRIES, self::INITIAL_WAIT);
	}

	public function _query($prompt, $system = '', $params = array())
	{
		$payload = $this->getPayload($prompt, $system, $params);

		if (isset($params['model']))
		{
			$this->last_used_model = $params['model'];
		}
		else
		{
			$this->last_used_model = $this->model;
		}

		// Debug
		if ($cache = $this->getFromCache($payload))
		{
			$response = $cache;
		}
		else
		{
			if (!$response = $this->chat($payload))
				throw new \Exception('No response from AI API.');

			$info = $this->curl_info;

			if ($info['http_code'] !== 200)
			{
				$data = json_decode($response, true) ?? array();
				$errorMessage = sprintf('AI API error code: %d.', $info['http_code']);

				if (!empty($data['error']['message']))
				{
					$errorMessage .= ' Error message: ' . $data['error']['message'];
				}

				throw new \Exception(esc_html(wp_strip_all_tags($errorMessage)), (int) $info['http_code']);
			}

			$this->saveToCache($payload, $response);
		}

		return $this->getContent($response);
	}

	public static function retry(callable $callable, array $arg, $max_retries = 5, $initial_wait = 5, $exponent = 2)
	{
		try
		{
			return call_user_func_array($callable, $arg);
		}
		catch (\Exception $e)
		{
			/*
			if ($e->getCode() != 429)
				throw $e;
			*/

			if ($max_retries > 0)
			{
				usleep($initial_wait * 1E6);
				return self::retry($callable, $arg, $max_retries - 1, $initial_wait * $exponent, $exponent);
			}

			throw $e;
		}
	}

	private function saveToCache(array $payload, $response)
	{
		if (!\ContentEgg\application\Plugin::isDevEnvironment())
			return;

		$data = '';

		if (isset($payload['model']))
			$data .= 'Model: ' . $payload['model'] . "\n";

		if (isset($payload['temperature']))
			$data .= 'Temperature: ' . $payload['temperature'] . "\n";

		if (isset($payload['system']))
			$data .= 'System: ' . $payload['system'] . "\n";

		foreach ($payload['messages'] as $m)
		{
			$data .= $m['role'] . ': ' . $m['content'] . "\n";
		}

		$data .= "----------------------------\n";
		$data .=  $this->getContent($response);
		$data .= "\n============================\n";

		$data .= $response;

		if (!file_put_contents($this->getCacheFileName($payload), $data))
			return false;
	}

	private function getFromCache(array $payload)
	{
		if (!\ContentEgg\application\Plugin::isDevEnvironment())
			return;

		$filename = $this->getCacheFileName($payload);

		if (file_exists($filename) && is_readable($filename) && filectime($filename) > time() - self::DEBUG_CACHE_TTL)
		{
			$data = file_get_contents($filename);
			$parts = explode("============================", $data);
			if (isset($parts[1]))
				return trim($parts[1]);
			else
				return $parts[0];
		}

		return false;
	}

	private function getCacheFileName(array $payload)
	{
		$to_string = array();
		array_walk_recursive($payload, function ($v) use (&$to_string)
		{
			$to_string[] = $v;
		});
		$to_string = implode('', $to_string);

		$file_name = sanitize_text_field(md5($to_string)) . '.txt';
		return trailingslashit($this->getTemporaryDirectory()) . $file_name;
	}

	protected function getTemporaryDirectory()
	{
		$upload_dir = \wp_upload_dir();
		$dir = $upload_dir['basedir'] . '/ce-debug-ai';

		if (is_dir($dir))
			return $dir;

		$files = array(
			array(
				'file' => 'index.html',
				'content' => '',
			),
			array(
				'file' => '.htaccess',
				'content' => 'deny from all',
			),
		);

		foreach ($files as $file)
		{
			if (\wp_mkdir_p($dir) && !file_exists(trailingslashit($dir) . $file['file']))
			{
				if ($file_handle = @fopen(trailingslashit($dir) . $file['file'], 'w'))
				{
					fwrite($file_handle, $file['content']);
					fclose($file_handle);
				}
			}
		}

		if (!is_dir($dir))
			throw new \Exception('Can not create temporary directory.');

		return $dir;
	}

	public function chat(array $payload = array())
	{
		if ($this->openrouter_models && $this instanceof OpenRouterClient)
		{
			$openrouter_models = $this->openrouter_models;
			$openrouter_model = array_shift($openrouter_models);

			if ($openrouter_model && !isset($payload['model']))
				$payload['model'] = $openrouter_model;

			if ($openrouter_models && !isset($payload['models']))
				$payload['models'] = $openrouter_models;
		}

		if (!isset($payload['model']))
			$payload['model'] = $this->model;

		$headers = $this->getHeaders();

		return $this->sendRequest($this->getChatUrl(), $payload, $headers);
	}

	protected function sendRequest($url, array $payload, array $headers = array())
	{
		$curl_info = array(
			CURLOPT_URL            => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_ENCODING       => '',
			CURLOPT_MAXREDIRS      => 5,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_TIMEOUT        => self::TIMEOUT,
			CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
			CURLOPT_CUSTOMREQUEST  => 'POST',
			CURLOPT_POSTFIELDS     => json_encode($payload),
			CURLOPT_HTTPHEADER     => $headers,
		);

		$curl = curl_init();
		curl_setopt_array($curl, $curl_info);
		$response = curl_exec($curl);
		$this->curl_info = curl_getinfo($curl);
		curl_close($curl);

		return $response;
	}
}
