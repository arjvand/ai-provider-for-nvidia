<?php

declare(strict_types=1);

namespace Forgeia\NvidiaAiProvider\Models;

use Forgeia\NvidiaAiProvider\Provider\NvidiaProvider;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Files\DTO\File;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\ImageGeneration\Contracts\ImageGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

/**
 * Class for an NVIDIA image generation model using the GenAI API.
 *
 * @since 1.0.0
 * @since 1.5.0 Use the FLUX 3 GenAI API instead of the OpenAI-compatible Images API.
 */
class NvidiaImageGenerationModel extends AbstractApiBasedModel implements ImageGenerationModelInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 * @since 1.5.0 Use the FLUX 3 GenAI API.
	 */
	final public function generateImageResult( array $prompt ): GenerativeAiResult {
		$params = $this->prepareGenerateImageParams( $prompt );

		$request = new Request(
			HttpMethodEnum::POST(),
			NvidiaProvider::genAiUrl( $this->metadata()->getId() ),
			array( 'Content-Type' => 'application/json' ),
			$params,
			$this->getRequestOptions()
		);

		// Add authentication credentials to the request.
		$request = $this->getRequestAuthentication()->authenticateRequest( $request );

		// Send and process the request.
		$response = $this->getHttpTransporter()->send( $request );
		ResponseUtil::throwIfNotSuccessful( $response );

		return $this->parseResponseToGenerativeAiResult( $response );
	}

	/**
	 * Prepares the prompt and configuration into parameters for the API request.
	 *
	 * @since 1.5.0
	 *
	 * @param list<Message> $prompt The prompt to generate an image for.
	 * @return array<string, mixed> The parameters for the API request.
	 */
	private function prepareGenerateImageParams( array $prompt ): array {
		$candidateCount = $this->getConfig()->getCandidateCount();
		if ( null !== $candidateCount && $candidateCount > 1 ) {
			throw new InvalidArgumentException(
				'FLUX 3 supports one image per request.'
			);
		}

		$size = $this->prepareSizeParams();

		$params = array(
			'prompt' => $this->preparePromptParam( $prompt ),
			'width'  => $size['width'],
			'height' => $size['height'],
		);

		$customOptions = $this->getConfig()->getCustomOptions();

		if ( array_key_exists( 'steps', $customOptions ) ) {
			$steps = $customOptions['steps'];
			if ( ! is_int( $steps ) || $steps < 1 || $steps > 50 ) {
				throw new InvalidArgumentException(
					'The custom option "steps" must be an integer between 1 and 50.'
				);
			}
			$params['steps'] = $steps;
		}

		if ( array_key_exists( 'cfg_scale', $customOptions ) ) {
			$cfgScale = $customOptions['cfg_scale'];
			if ( ! is_int( $cfgScale ) && ! is_float( $cfgScale ) ) {
				throw new InvalidArgumentException(
					'The custom option "cfg_scale" must be a number between 1 and 20.'
				);
			}
			$cfgScale = (float) $cfgScale;
			if ( $cfgScale < 1.0 || $cfgScale > 20.0 ) {
				throw new InvalidArgumentException(
					'The custom option "cfg_scale" must be a number between 1 and 20.'
				);
			}
			$params['cfg_scale'] = $cfgScale;
		}

		return $params;
	}

	/**
	 * Prepares the prompt parameter for the API request.
	 *
	 * The GenAI API requires a single user message with a text part.
	 *
	 * @since 1.5.0
	 *
	 * @param list<Message> $messages The messages to prepare.
	 * @return string The prepared prompt parameter.
	 */
	private function preparePromptParam( array $messages ): string {
		if ( 1 !== count( $messages ) ) {
			throw new InvalidArgumentException(
				'The API requires a single user message as prompt.'
			);
		}

		$message = $messages[0];
		if ( ! $message->getRole()->isUser() ) {
			throw new InvalidArgumentException(
				'The API requires a user message as prompt.'
			);
		}

		foreach ( $message->getParts() as $part ) {
			$text = $part->getText();
			if ( null !== $text ) {
				return $text;
			}
		}

		throw new InvalidArgumentException(
			'The API requires a single text message part as prompt.'
		);
	}

	/**
	 * Prepares the image dimensions for the API request.
	 *
	 * FLUX 3 accepts sizes from 512 to 1568 in steps of 16, with a maximum
	 * area of 1,062,400 pixels.
	 *
	 * @since 1.5.0
	 *
	 * @return array{width:int,height:int} The prepared width and height.
	 */
	private function prepareSizeParams(): array {
		$config      = $this->getConfig();
		$aspectRatio = $config->getOutputMediaAspectRatio();

		// Use aspect ratio if set, as it is more specific.
		if ( null !== $aspectRatio ) {
			switch ( $aspectRatio ) {
				case '1:1':
					return array(
						'width'  => 1024,
						'height' => 1024,
					);
				case '3:2':
					return array(
						'width'  => 1248,
						'height' => 832,
					);
				case '2:3':
					return array(
						'width'  => 832,
						'height' => 1248,
					);
				default:
					throw new InvalidArgumentException(
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
						'The aspect ratio "' . $aspectRatio . '" is not supported.'
					);
			}
		}

		$orientation = $config->getOutputMediaOrientation();
		if ( null !== $orientation ) {
			if ( $orientation->isLandscape() ) {
				return array(
					'width'  => 1248,
					'height' => 832,
				);
			}
			if ( $orientation->isPortrait() ) {
				return array(
					'width'  => 832,
					'height' => 1248,
				);
			}
		}

		return array(
			'width'  => 1024,
			'height' => 1024,
		);
	}

	/**
	 * Parses the response from the API endpoint to a generative AI result.
	 *
	 * @since 1.5.0
	 *
	 * @param Response $response The response from the API endpoint.
	 * @return GenerativeAiResult The parsed generative AI result.
	 */
	private function parseResponseToGenerativeAiResult( Response $response ): GenerativeAiResult {
		/** @var array<string, mixed>|null $responseData */
		$responseData = $response->getData();
		$providerName = $this->providerMetadata()->getName();

		if ( null === $responseData ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw ResponseException::fromMissingData( $providerName, 'artifacts' );
		}

		if (
			! isset( $responseData['artifacts'] ) ||
			! is_array( $responseData['artifacts'] ) ||
			array() === $responseData['artifacts']
		) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw ResponseException::fromMissingData( $providerName, 'artifacts' );
		}

		$artifacts = array_values( $responseData['artifacts'] );
		$artifact  = $artifacts[0];

		if ( ! is_array( $artifact ) ) {
			throw ResponseException::fromInvalidData(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				$providerName,
				'artifacts[0]',
				'The value must be an associative array.'
			);
		}

		if (
			! isset( $artifact['base64'] ) ||
			! is_string( $artifact['base64'] ) ||
			'' === $artifact['base64']
		) {
			throw ResponseException::fromInvalidData(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				$providerName,
				'artifacts[0].base64',
				'The value must be a non-empty base64 string.'
			);
		}

		try {
			$file = new File( 'data:image/jpeg;base64,' . $artifact['base64'] );
		} catch ( InvalidArgumentException $e ) {
			throw ResponseException::fromInvalidData(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				$providerName,
				'artifacts[0].base64',
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				$e->getMessage()
			);
		}

		$finishReason = isset( $artifact['finishReason'] ) && is_string( $artifact['finishReason'] )
			? $artifact['finishReason']
			: '';

		$message   = new Message( MessageRoleEnum::model(), array( new MessagePart( $file ) ) );
		$candidate = new Candidate( $message, self::parseFinishReason( $finishReason ) );

		return new GenerativeAiResult(
			'',
			array( $candidate ),
			new TokenUsage( 0, 0, 0 ),
			$this->providerMetadata(),
			$this->metadata(),
			array( 'artifacts' => $artifacts )
		);
	}

	/**
	 * Maps a GenAI API finish reason to the SDK finish reason.
	 *
	 * @since 1.5.0
	 *
	 * @param string $finishReason The provider finish reason.
	 * @return FinishReasonEnum The SDK finish reason.
	 */
	private static function parseFinishReason( string $finishReason ): FinishReasonEnum {
		switch ( strtoupper( $finishReason ) ) {
			case 'SUCCESS':
				return FinishReasonEnum::stop();
			case 'CONTENT_FILTERED':
				return FinishReasonEnum::contentFilter();
			default:
				return FinishReasonEnum::error();
		}
	}
}
