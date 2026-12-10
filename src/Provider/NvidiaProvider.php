<?php

declare(strict_types=1);

namespace Forgeia\NvidiaAiProvider\Provider;

use Forgeia\NvidiaAiProvider\Metadata\NvidiaModelMetadataDirectory;
use Forgeia\NvidiaAiProvider\Models\NvidiaEmbeddingGenerationModel;
use Forgeia\NvidiaAiProvider\Models\NvidiaImageGenerationModel;
use Forgeia\NvidiaAiProvider\Models\NvidiaTextGenerationModel;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;

/**
 * Class for the Forgeia AI Provider for NVIDIA.
 *
 * @since 1.0.0
 */
class NvidiaProvider extends AbstractApiProvider {

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected static function baseUrl(): string {
		return 'https://integrate.api.nvidia.com/v1';
	}

	/**
	 * Returns a URL for the NVIDIA GenAI API.
	 *
	 * @since 1.5.0
	 *
	 * @param string $path Optional path relative to the GenAI API base URL.
	 * @return string The full GenAI API URL.
	 */
	public static function genAiUrl( string $path = '' ): string {
		$base = 'https://ai.api.nvidia.com/v1/genai';

		return '' === $path ? $base : $base . '/' . ltrim( $path, '/' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected static function createModel(
		ModelMetadata $modelMetadata,
		ProviderMetadata $providerMetadata
	): ModelInterface {
		$capabilities = $modelMetadata->getSupportedCapabilities();
		foreach ( $capabilities as $capability ) {
			if ( $capability->isTextGeneration() ) {
				return new NvidiaTextGenerationModel( $modelMetadata, $providerMetadata );
			}
			if ( $capability->isImageGeneration() ) {
				return new NvidiaImageGenerationModel( $modelMetadata, $providerMetadata );
			}
		}

		foreach ( $capabilities as $capability ) {
			if ( $capability->isEmbeddingGeneration() ) {
				if ( ! interface_exists( EmbeddingGenerationModelInterface::class ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
					throw new RuntimeException(
						'Embedding model "' . $modelMetadata->getId() . '" requires AI Client 1.4 or later, which provides embedding generation support.' // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
					);
				}
				return new NvidiaEmbeddingGenerationModel( $modelMetadata, $providerMetadata );
			}
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		throw new RuntimeException(
			'Unsupported model capabilities for "' . $modelMetadata->getId() . '": ' . implode( ', ', $capabilities ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected static function createProviderMetadata(): ProviderMetadata {
		$providerMetadataArgs = array(
			'nvidia',
			'NVIDIA',
			ProviderTypeEnum::cloud(),
			'https://build.nvidia.com/',
			RequestAuthenticationMethod::apiKey(),
		);
		// Provider description support was added in 1.2.0.
		if ( version_compare( AiClient::VERSION, '1.2.0', '>=' ) ) {
			// For WordPress, we should translate the description.
			if ( function_exists( '__' ) ) {
                // phpcs:ignore Generic.Files.LineLength.TooLong
				$providerMetadataArgs[] = __( 'Text, image, vision, and embedding generation with NVIDIA NIM models.', 'forgeia-ai-provider-for-nvidia' );
			} else {
				$providerMetadataArgs[] = 'Text, image, vision, and embedding generation with NVIDIA NIM models.';
			}
		}
		// Provider logoPath support was added in 1.3.0.
		if ( version_compare( AiClient::VERSION, '1.3.0', '>=' ) ) {
			$providerMetadataArgs[] = dirname( __DIR__, 2 ) . '/assets/images/nvidia-logo-vert-blk.png';
		}
		return new ProviderMetadata( ...$providerMetadataArgs );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		// Check valid API access by attempting to list models.
		return new ListModelsApiBasedProviderAvailability(
			static::modelMetadataDirectory()
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @since 1.0.0
	 */
	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new NvidiaModelMetadataDirectory();
	}
}
