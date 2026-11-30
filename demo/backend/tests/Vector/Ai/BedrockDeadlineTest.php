<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use AsyncAws\Core\Configuration;
use AsyncAws\Core\Credentials\CredentialProvider;
use AsyncAws\Core\Credentials\Credentials;
use Kinetis\AwsSigV4\SignedTransport;
use Kinetis\AwsSigV4\SigV4SigningClient;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\VectorAi\AiTransports;
use Kinetis\VectorAi\Config\AiConfig;
use Kinetis\VectorAi\Feature;
use Kinetis\VectorAi\Providers\ProviderResolver;
use Kinetis\VectorAi\Secrets\CredentialStore;
use Kinetis\VectorAi\Settings\AiSettingsReader;
use Kinetis\VectorAi\Testing\ScriptedReplies;
use NeuronAI\Chat\Messages\UserMessage;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A Bedrock call is bounded by its feature's deadline as an HTTP
 * provider's is: a signing client's deadline is its transport's, so
 * AiTransports builds one per region and deadline, and a filter (30
 * seconds) goes through the one built for 30 seconds, not the one for
 * VECTOR_AI_TIMEOUT.
 */
final class BedrockDeadlineTest extends AiTestCase
{
    private const string REGION = 'eu-central-1';

    #[\Override]
    protected function aiConfig(): array
    {
        return [
            'VECTOR_AI_TIMEOUT' => '90',
            'VECTOR_AI_PROVIDERS' => 'test-aws',
            'VECTOR_AI_TEST_AWS_TYPE' => 'bedrock',
            'VECTOR_AI_TEST_AWS_REGION' => self::REGION,
            'VECTOR_AI_TEST_AWS_MODELS' => 'amazon.nova-lite-v1:0',
        ];
    }

    public function testEachFeatureGoesThroughTheSigningClientOfItsDeadline(): void
    {
        $config = $this->app->get(AiConfig::class);
        self::assertInstanceOf(AiConfig::class, $config);
        self::assertSame(90.0, $config->timeout);
        self::assertSame(30.0, Feature::Filters->timeout());

        $answered = [];
        $transports = new AiTransports(bedrock: [
            AiTransports::bedrockKey(self::REGION, 90.0) => self::signingClient('90 seconds', $answered),
            AiTransports::bedrockKey(self::REGION, 30.0) => self::signingClient('30 seconds', $answered),
        ]);

        $this->resolver($config, $transports)->for(Feature::Filters, $this->user())->provider->chat(new UserMessage('Hello'));
        self::assertSame(['30 seconds'], $answered, 'a filter call took the transport bound by VECTOR_AI_TIMEOUT');

        $this->resolver($config, $transports)->for(Feature::Writing, $this->user())->provider->chat(new UserMessage('Hello'));
        self::assertSame(['30 seconds', '90 seconds'], $answered, 'a feature with no deadline of its own takes VECTOR_AI_TIMEOUT');
    }

    public function testTheTransportsBuildASigningClientForEveryDeadline(): void
    {
        $config = $this->app->get(AiConfig::class);
        self::assertInstanceOf(AiConfig::class, $config);
        $provider = $config->providers['test-aws'];
        $transports = AiTransports::fromConfig($config);

        self::assertNotSame($transports->bedrock($provider, 90.0), $transports->bedrock($provider, 30.0));
        $this->expectException(\LogicException::class);
        $transports->bedrock($provider, 45.0);
    }

    /**
     * A signing client over fixed credentials that answers in process,
     * adding $label to $answered for every request it sends.
     *
     * @param list<string> $answered
     */
    private static function signingClient(string $label, array &$answered): SigV4SigningClient
    {
        $credentials = new class implements CredentialProvider {
            public function getCredentials(Configuration $configuration): ?Credentials
            {
                return new Credentials('AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY');
            }
        };
        $transport = SignedTransport::answeredInProcess(static function () use ($label, &$answered): MockResponse {
            $answered[] = $label;

            return new MockResponse((string) json_encode([
                'output' => ['message' => ['role' => 'assistant', 'content' => [['text' => 'ok']]]],
                'stopReason' => 'end_turn',
                'usage' => ['inputTokens' => 1, 'outputTokens' => 1, 'totalTokens' => 2],
            ]), ['http_code' => 200, 'response_headers' => ['Content-Type' => 'application/json']]);
        });

        return new SigV4SigningClient('https://bedrock-runtime.' . self::REGION . '.amazonaws.com', self::REGION, 'bedrock', $credentials, transport: $transport);
    }

    private function resolver(AiConfig $config, AiTransports $transports): ProviderResolver
    {
        $credentials = $this->app->get(CredentialStore::class);
        $settings = $this->app->get(AiSettingsReader::class);
        $replies = $this->app->get(ScriptedReplies::class);
        self::assertInstanceOf(CredentialStore::class, $credentials);
        self::assertInstanceOf(AiSettingsReader::class, $settings);
        self::assertInstanceOf(ScriptedReplies::class, $replies);

        return new ProviderResolver($config, $transports, $credentials, $settings, $replies);
    }

    private function user(): CurrentUserInterface
    {
        $user = $this->createStub(CurrentUserInterface::class);
        $user->method('id')->willReturn('test-1');

        return $user;
    }
}
