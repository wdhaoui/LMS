<?php

namespace UJM\ExoBundle\Tests\Library\Correction;

use Claroline\CoreBundle\Library\Configuration\PlatformConfigurationHandler;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Bridge\Anthropic\Factory;
use Symfony\AI\Platform\StructuredOutput\PlatformSubscriber;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use UJM\ExoBundle\Library\Correction\AiCorrectionException;
use UJM\ExoBundle\Library\Correction\AiCorrector;

/**
 * Uses the real Symfony AI platform, only the HTTP calls are mocked.
 */
class AiCorrectorTest extends TestCase
{
    private const GRADE = ['justification' => 'ok', 'score' => 3.5, 'feedback' => 'Bien', 'needsReview' => false];

    /** @var array the body of the last request sent to the API */
    private array $request = [];
    private int $calls = 0;
    private string $apiKey = 'sk-ant-test';

    public function testCorrect(): void
    {
        $result = $this->correct($this->createResponse(self::GRADE));

        $this->assertSame(3.5, $result->grade->score);
        $this->assertSame('Bien', $result->grade->feedback);
        $this->assertFalse($result->grade->needsReview);
        $this->assertSame(120, $result->inputTokens);
        $this->assertSame(45, $result->outputTokens);

        $this->assertSame('claude-opus-5-6', $this->request['model']);
        $this->assertSame('medium', $this->request['output_config']['effort']);
        $this->assertSame('json_schema', $this->request['output_config']['format']['type']);
        $this->assertGreaterThanOrEqual(16000, $this->request['max_tokens']);
        $this->assertArrayNotHasKey('temperature', $this->request);

        $sent = json_encode($this->request);
        $this->assertStringContainsString('BAREME', $sent);
        $this->assertStringContainsString('return $a <=> $b;', $sent);
    }

    public function testRichTextIsConverted(): void
    {
        $this->correct($this->createResponse(self::GRADE), '<p>if ($a &lt; 1)&nbsp;{</p><p>}</p>', 'text');

        $this->assertStringContainsString('if ($a < 1) {\\\\n}', json_encode($this->request, JSON_UNESCAPED_SLASHES));
    }

    public function testBlankAnswerDoesNotCallTheApi(): void
    {
        $result = $this->correct($this->createResponse(self::GRADE), "<p>&nbsp;</p>\n", 'text');

        $this->assertSame(0.0, $result->grade->score);
        $this->assertSame(0, $this->calls);
    }

    public function testScoreOutOfTheScaleNeedsReview(): void
    {
        $result = $this->correct($this->createResponse(['score' => 50] + self::GRADE));

        $this->assertSame(5.0, $result->grade->score);
        $this->assertTrue($result->grade->needsReview);
    }

    /**
     * @dataProvider provideErrors
     */
    public function testErrors(callable $response, bool $retryable, string $errorCode, ?int $retryAfter = null): void
    {
        try {
            $this->correct($response());
            $this->fail('An exception was expected.');
        } catch (AiCorrectionException $e) {
            $this->assertSame($retryable, $e->isRetryable(), $e->getMessage());
            $this->assertSame($errorCode, $e->getErrorCode());
            $this->assertSame($retryAfter, $e->getRetryAfter());
        }
    }

    public static function provideErrors(): iterable
    {
        $error = json_encode(['type' => 'error', 'error' => ['type' => 'error', 'message' => 'Nope']]);

        yield 'rate limit' => [fn () => new MockResponse($error, ['http_code' => 429, 'response_headers' => ['retry-after' => '12']]), true, 'rate_limit', 12];
        yield 'overloaded' => [fn () => new MockResponse($error, ['http_code' => 529]), true, 'unavailable'];
        yield 'server error' => [fn () => new MockResponse($error, ['http_code' => 500]), true, 'unavailable'];
        yield 'network' => [fn () => fn () => throw new TransportException('Timeout'), true, 'unavailable'];
        yield 'bad key' => [fn () => new MockResponse($error, ['http_code' => 401]), false, 'invalid_key'];
        yield 'no access' => [fn () => new MockResponse($error, ['http_code' => 403]), false, 'invalid_key'];
        yield 'unknown model' => [fn () => new MockResponse($error, ['http_code' => 404]), false, 'unknown_model'];
        yield 'bad request' => [fn () => new MockResponse($error, ['http_code' => 400]), false, 'bad_request'];
        yield 'no credit' => [fn () => new MockResponse('{"error": {"message": "Your credit balance is too low"}}', ['http_code' => 400]), false, 'no_credit'];
        yield 'refusal' => [fn () => self::createResponse(null, 'refusal'), false, 'refused'];
        yield 'truncated' => [fn () => self::createResponse('{"justification": "o', 'max_tokens'), false, 'invalid_output'];
        yield 'schema not respected' => [fn () => self::createResponse(self::GRADE, 'schema_enforcement_failed'), true, 'invalid_output'];
        yield 'malformed' => [fn () => self::createResponse('oops'), true, 'invalid_output'];
    }

    public function testKeyIdInsteadOfTheKey(): void
    {
        $this->apiKey = 'apikey_0123';
        $this->testErrors(fn () => new MockResponse('{}', ['http_code' => 401]), false, 'key_format');
    }

    private function correct(callable|MockResponse $response, string $answer = 'return $a <=> $b;', string $contentType = 'code')
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($response) {
            ++$this->calls;
            $this->request = json_decode($options['body'], true);

            return is_callable($response) ? $response() : $response;
        });

        // done by the AiBundle in the app
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new PlatformSubscriber());

        $corrector = new AiCorrector(Factory::createPlatform($this->apiKey, $client, eventDispatcher: $dispatcher), $this->createMock(PlatformConfigurationHandler::class), $this->apiKey);

        return $corrector->correct([
            'title' => 'Tri',
            'content' => '<p>Comparez</p>',
            'contentType' => $contentType,
            'score' => ['type' => 'manual', 'max' => 5],
            'aiCorrection' => ['mode' => 'auto', 'criteria' => 'BAREME'],
        ], $answer, 'claude-opus-5-6', 'medium');
    }

    private static function createResponse(array|string|null $grade, string $stopReason = 'end_turn'): MockResponse
    {
        $content = [['type' => 'thinking', 'thinking' => '', 'signature' => 'abc']];
        if (null !== $grade) {
            $content[] = ['type' => 'text', 'text' => is_array($grade) ? json_encode($grade) : $grade];
        }

        return new MockResponse(json_encode([
            'id' => 'msg_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-6',
            'content' => $content,
            'stop_reason' => $stopReason,
            'usage' => ['input_tokens' => 120, 'output_tokens' => 45],
        ]), ['response_headers' => ['content-type' => 'application/json']]);
    }
}
