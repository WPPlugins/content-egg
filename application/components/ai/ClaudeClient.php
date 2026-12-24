<?php

namespace ContentEgg\application\components\ai;;

defined('\ABSPATH') || exit;

/**
 * ClaudeClient class file
 *
 * @author keywordrush.com <support@keywordrush.com>
 * @link https://www.keywordrush.com
 * @copyright Copyright &copy; 2026 keywordrush.com
 */

class ClaudeClient extends AiClient
{
	const API_VERSION = '2023-06-01';
	// Thinking (on by default on current models) counts against max_tokens.
	const MAX_TOKENS = 16000;

	public function getChatUrl()
	{
		return 'https://api.anthropic.com/v1/messages';
	}

	public function getHeaders()
	{
		return array(
			'Content-Type: application/json',
			'x-api-key:' . $this->api_key,
			'anthropic-version: ' . self::API_VERSION,
		);
	}

	public function getPayload($prompt, $system = '', $params = array())
	{
		$payload = $messages = array();

		if ($system)
			$payload['system'] = $system;

		$message = array(
			'role' => 'user',
			'content' => $prompt,
		);

		$messages[] = $message;
		$payload['messages'] = $messages;
		$payload['max_tokens'] = self::MAX_TOKENS;
		$payload = array_merge($params, $payload);

		return $payload;
	}

	public function getContent($response)
	{
		if (!$data = json_decode($response, true))
			throw new \Exception('Invalid JSON formatting.');

		// Current models may put a thinking block before the text.
		$content = '';
		foreach ($data['content'] ?? array() as $block)
		{
			if (($block['type'] ?? '') === 'text')
				$content .= $block['text'];
		}

		if ($content === '')
			throw new \Exception('No content in the claude response.');

		if (isset($data['usage']))
			$this->last_usage = $data['usage'];
		else
			$this->last_usage = array();

		return $content;
	}
}
