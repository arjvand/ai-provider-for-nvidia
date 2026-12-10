# Forgeia AI Provider for NVIDIA

Forgeia AI Provider for NVIDIA for the [PHP AI Client](https://github.com/wordpress/php-ai-client) SDK. Works as both a Composer package and a WordPress plugin.

## Requirements

- PHP 7.4 or higher
- When using with WordPress, requires WordPress 6.9 or higher with the [wordpress/php-ai-client](https://github.com/wordpress/php-ai-client) plugin installed, or WordPress 7.0 or higher, which bundles the AI Client SDK (WordPress 7.2 bundles AI Client 1.5.1)
- Embedding generation requires AI Client 1.4 or higher. WordPress 7.2 bundles AI Client 1.5.1 and supports embeddings natively. WordPress 7.0 and 7.1 bundle AI Client 1.3.1, which does not include embedding support.

## Installation

### As a Composer Package

```
composer require forgeia/forgeia-ai-provider-for-nvidia
```

### As a WordPress Plugin

1. Download the plugin files
2. Upload to `/wp-content/plugins/forgeia-ai-provider-for-nvidia/`
3. Ensure the PHP AI Client plugin is installed and activated
4. Activate the plugin through the WordPress admin

## Usage

### With WordPress

The provider automatically registers itself with the PHP AI Client on the `init` hook. Simply ensure both plugins are active and configure your API key:

```php
// Set your NVIDIA API key (or use the NVIDIA_API_KEY environment variable)
putenv('NVIDIA_API_KEY=your-api-key');

// Use the provider
$result = AiClient::prompt('Hello, world!')
    ->usingProvider('nvidia')
    ->generateTextResult();
```

### As a Standalone Package

```php
use WordPress\AiClient\AiClient;
use Forgeia\NvidiaAiProvider\Provider\NvidiaProvider;

// Register the provider
$registry = AiClient::defaultRegistry();
$registry->registerProvider(NvidiaProvider::class);

// Set your API key
putenv('NVIDIA_API_KEY=your-api-key');

// Generate text
$result = AiClient::prompt('Explain quantum computing')
    ->usingProvider('nvidia')
    ->generateTextResult();

echo $result->toText();
```

![NVIDIA AI Connector settings page](assets/screenshot-1.png)

## Supported Models

Models are discovered from the NVIDIA NIM API and classified by capability using explicit allowlists, with FLUX 3 Image Klein added as a built-in image model. This includes text generation models (NVIDIA Nemotron 3 Ultra and 3.5, Mistral Large 4, Poolside Laguna, BigCode StarCoder2, and others), vision / multimodal models that accept images (including NVIDIA Nemotron 3.5 Super VL, NVIDIA Cosmos Reason2, Google Gemma 3, Moonshot Kimi K3.1 Pro, Thinking Machines Inkling 2 Mini and Small, Mistral Large 4, Step 5, and GLM 5.3), image generation with FLUX 3 Image Klein through NVIDIA's GenAI API, and embedding models (Nemotron 3.5 Embed, NVCLIP, NV-EmbedQA, Arctic Embed). Embedding generation requires AI Client 1.4+; it is available natively on WordPress 7.2 (AI Client 1.5.1) and unavailable on WordPress 7.0/7.1, which bundle AI Client 1.3.1. See the [NVIDIA Build](https://build.nvidia.com/) for the full list of available models.

## Configuration

The provider uses the `NVIDIA_API_KEY` environment variable for authentication. You can set this in your environment or via PHP:

```php
putenv('NVIDIA_API_KEY=your-api-key');
```

## License

GPL-2.0-or-later
