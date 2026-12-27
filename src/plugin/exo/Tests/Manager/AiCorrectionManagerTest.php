<?php

namespace UJM\ExoBundle\Tests\Manager;

use Claroline\AppBundle\Persistence\ObjectManager;
use Claroline\CoreBundle\Library\Configuration\PlatformConfigurationHandler;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use UJM\ExoBundle\Entity\Attempt\AiCorrection;
use UJM\ExoBundle\Entity\Attempt\Answer;
use UJM\ExoBundle\Entity\Attempt\Paper;
use UJM\ExoBundle\Library\Correction\AiCorrectionException;
use UJM\ExoBundle\Library\Correction\AiCorrectionResult;
use UJM\ExoBundle\Library\Correction\AiCorrector;
use UJM\ExoBundle\Library\Correction\AiGrade;
use UJM\ExoBundle\Library\Options\AiCorrectionMode;
use UJM\ExoBundle\Library\Testing\Json\JsonDataTestCase;
use UJM\ExoBundle\Library\Testing\Persister;
use UJM\ExoBundle\Manager\AiCorrectionManager;
use UJM\ExoBundle\Manager\Attempt\PaperManager;

class AiCorrectionManagerTest extends JsonDataTestCase
{
    private ?ObjectManager $om = null;
    private ?AiCorrector $corrector = null;
    private ?AiCorrectionManager $manager = null;
    private ?Paper $paper = null;
    /** @var Answer[] */
    private ?array $answers = [];
    /** @var Envelope[] */
    private ?array $messages = [];

    protected function setUp(): void
    {
        parent::setUp();

        $container = $this->client->getContainer();
        $this->om = $container->get('Claroline\AppBundle\Persistence\ObjectManager');
        $persist = $container->get(Persister::class);

        $questions = [];
        foreach ([AiCorrectionMode::AUTO, AiCorrectionMode::SUGGESTION, AiCorrectionMode::NONE] as $mode) {
            $question = $persist->openQuestion($mode);
            $question->getInteraction()->setAiMode($mode);
            $question->getInteraction()->setAiCriteria('secret criteria');
            $questions[] = $question;
        }

        $this->paper = $container->get('ujm_exo.generator.paper')->create(
            $persist->exercise('my exercise', $questions, $persist->user('bob'))
        );
        $this->paper->setEnd(new \DateTime());
        foreach ($questions as $question) {
            $answer = new Answer();
            $answer->setQuestionId($question->getUuid());
            $answer->setIp('127.0.0.1');
            $answer->setData(json_encode('my answer'));
            $this->paper->addAnswer($answer);
            $this->answers[] = $answer;
        }
        $this->om->persist($this->paper);
        $this->om->flush();

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message, array $stamps = []) {
            return $this->messages[] = new Envelope($message, $stamps);
        });
        $config = $this->createMock(PlatformConfigurationHandler::class);
        $config->method('getParameter')->willReturn('claude-opus-5-6');

        $this->corrector = $this->createMock(AiCorrector::class);
        $this->manager = new AiCorrectionManager(
            $this->om,
            $bus,
            new NullLogger(),
            $config,
            $this->corrector,
            $container->get('UJM\ExoBundle\Manager\CorrectionManager')
        );
    }

    public function testNothingIsRequestedWhenDisabled(): void
    {
        $this->corrector->method('isEnabled')->willReturn(false);
        $this->manager->requestPaper($this->paper);

        $this->assertCount(0, $this->messages);
        $this->assertCount(0, $this->getCorrections());
    }

    public function testOneMessageByAnswer(): void
    {
        $corrections = $this->request();
        // the same paper may be ended twice
        $this->manager->requestPaper($this->paper);

        $this->assertCount(2, $corrections);
        $this->assertCount(2, $this->messages);
        $this->assertSame(AiCorrection::PENDING, $corrections[0]->getStatus());
    }

    public function testAutoGivesTheScoreAndEscapesTheFeedback(): void
    {
        $this->process(new AiGrade('why', 7, 'Use `<?php` <script>', false));

        $this->assertSame(AiCorrection::APPLIED, $this->getCorrections()[0]->getStatus());
        $this->assertEquals(7, $this->answers[0]->getScore());
        $this->assertSame('Use <code>&lt;?php</code> &lt;script&gt;', $this->answers[0]->getFeedback());
        $this->assertSame('my answer', json_decode($this->answers[0]->getData()));
    }

    public function testAutoWaitsForTheTeacherWhenReviewIsNeeded(): void
    {
        $this->process(new AiGrade('why', 7, 'ok', true));

        $this->assertSame(AiCorrection::SUGGESTED, $this->getCorrections()[0]->getStatus());
        $this->assertNull($this->answers[0]->getScore());
    }

    public function testSuggestionDoesNotGiveTheScore(): void
    {
        $this->process(new AiGrade('why', 7, 'ok', false), 1);

        $this->assertSame(AiCorrection::SUGGESTED, $this->getCorrections()[1]->getStatus());
        $this->assertNull($this->answers[1]->getScore());
    }

    public function testTeacherHasPriority(): void
    {
        $corrections = $this->request();
        $this->answers[0]->setScore(2);
        $this->om->flush();

        $this->corrector->expects($this->never())->method('correct');
        $this->manager->process($corrections[0], 'm', 'low');

        $this->assertSame(AiCorrection::REVIEWED, $corrections[0]->getStatus());
        $this->assertEquals(2, $this->answers[0]->getScore());
    }

    public function testTemporaryErrorsAreRetriedThenFail(): void
    {
        $correction = $this->request()[0];
        $this->messages = [];
        $this->corrector->method('correct')->willThrowException(new AiCorrectionException('Overloaded', AiCorrectionException::UNAVAILABLE, true));

        for ($i = 0; $i < 4; ++$i) {
            $this->manager->process($correction, 'm', 'low');
        }

        $delays = array_map(fn (Envelope $envelope) => $envelope->last(DelayStamp::class)->getDelay(), $this->messages);
        $this->assertSame([30000, 60000, 120000], $delays);
        $this->assertSame(AiCorrection::FAILED, $correction->getStatus());
        $this->assertSame('Overloaded', $correction->getError());

        $this->manager->restart($correction);
        $this->assertSame(AiCorrection::PENDING, $correction->getStatus());
    }

    public function testCriteriaAreHidden(): void
    {
        $steps = $this->paper->getStructure(true)['steps'];

        $this->assertStringContainsString('secret criteria', json_encode($steps));
        $this->assertStringNotContainsString('secret criteria', json_encode(PaperManager::hideAiCriteria($steps)));
    }

    /**
     * @return AiCorrection[]
     */
    private function request(): array
    {
        $this->corrector->method('isEnabled')->willReturn(true);
        $this->manager->requestPaper($this->paper);

        return $this->getCorrections();
    }

    private function process(AiGrade $grade, int $index = 0): void
    {
        $corrections = $this->request();
        $this->corrector->method('correct')->willReturn(new AiCorrectionResult($grade, 'claude-opus-5-6', 10, 20));
        $this->manager->process($corrections[$index], 'claude-opus-5-6', 'medium');
    }

    /**
     * @return AiCorrection[]
     */
    private function getCorrections(): array
    {
        return array_values($this->om->getRepository(AiCorrection::class)->findByPaper($this->paper));
    }
}
