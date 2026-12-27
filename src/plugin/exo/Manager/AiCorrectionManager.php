<?php

namespace UJM\ExoBundle\Manager;

use Claroline\AppBundle\Persistence\ObjectManager;
use Claroline\CoreBundle\Library\Configuration\PlatformConfigurationHandler;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use UJM\ExoBundle\Entity\Attempt\AiCorrection;
use UJM\ExoBundle\Entity\Attempt\Paper;
use UJM\ExoBundle\Library\Correction\AiCorrectionException;
use UJM\ExoBundle\Library\Correction\AiCorrector;
use UJM\ExoBundle\Library\Item\ItemType;
use UJM\ExoBundle\Library\Options\AiCorrectionMode;
use UJM\ExoBundle\Messenger\Message\CorrectAnswer;
use UJM\ExoBundle\Repository\AiCorrectionRepository;

/**
 * Manages the life cycle of the corrections made by the AI.
 */
class AiCorrectionManager
{
    private const MAX_TRIES = 4;

    /** Delay before the second try (in seconds), then it is doubled each time. */
    private const RETRY_DELAY = 30;

    private AiCorrectionRepository $repository;

    public function __construct(
        private readonly ObjectManager $om,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
        private readonly PlatformConfigurationHandler $config,
        private readonly AiCorrector $corrector,
        private readonly CorrectionManager $correctionManager
    ) {
        $this->repository = $this->om->getRepository(AiCorrection::class);
    }

    /**
     * Asks the correction of the open questions of a finished paper.
     */
    public function requestPaper(Paper $paper): void
    {
        if (!$this->corrector->isEnabled()) {
            return;
        }

        $existing = $this->repository->findByPaper($paper);

        $corrections = [];
        foreach ($paper->getAnswers() as $answer) {
            if (null !== $answer->getScore() || empty($answer->getData()) || isset($existing[$answer->getId()])) {
                continue;
            }

            $question = $paper->getQuestion($answer->getQuestionId());
            $mode = $question['aiCorrection']['mode'] ?? AiCorrectionMode::NONE;
            if (ItemType::OPEN !== ($question['type'] ?? null) || empty($question['hasExpectedAnswers']) || AiCorrectionMode::NONE === $mode) {
                continue;
            }

            $corrections[] = $correction = new AiCorrection($answer, $mode);
            $this->om->persist($correction);
        }

        $this->om->flush();

        foreach ($corrections as $correction) {
            $this->dispatch($correction);
        }
    }

    /**
     * Asks again for a correction, after an error for example.
     */
    public function restart(AiCorrection $correction): void
    {
        if (!$this->corrector->isEnabled() || null !== $correction->getAnswer()->getScore()) {
            return;
        }

        $correction->restart();
        $this->om->persist($correction);
        $this->om->flush();

        $this->dispatch($correction);
    }

    /**
     * Calls the AI and stores its correction (called by the worker).
     */
    public function process(AiCorrection $correction, string $model, string $effort): void
    {
        // the same message may be received twice
        if (AiCorrection::PENDING !== $correction->getStatus()) {
            return;
        }

        $answer = $correction->getAnswer();
        if (null !== $answer->getScore()) {
            // a teacher has been faster than us
            $this->update($correction, fn () => $correction->review());

            return;
        }

        $this->update($correction, fn () => $correction->process());

        $question = $answer->getPaper()->getQuestion($answer->getQuestionId());

        try {
            $result = $this->corrector->correct($question, (string) json_decode($answer->getData(), true), $model, $effort);
        } catch (AiCorrectionException $e) {
            $this->handleError($correction, $e, $model, $effort);

            return;
        }

        // the call may be long, a teacher may have corrected the answer in the meantime
        $this->om->refresh($answer);
        $this->om->refresh($correction);

        if (null !== $answer->getScore() || AiCorrection::PROCESSING !== $correction->getStatus()) {
            return;
        }

        $this->update($correction, fn () => $correction->setResult($result));

        if ($correction->isApplicable()) {
            $this->correctionManager->save([[
                'id' => $answer->getUuid(),
                'questionId' => $answer->getQuestionId(),
                'type' => $question['type'],
                'score' => $correction->getScore(),
                'feedback' => $this->toHtml($correction->getFeedback()),
            ]]);

            $this->update($correction, fn () => $correction->apply());
        }
    }

    /**
     * Flags the corrections once a teacher has given a score.
     *
     * @param string[] $answerIds the UUIDs of the corrected answers
     */
    public function review(array $answerIds): void
    {
        foreach ($this->repository->findByAnswers($answerIds) as $correction) {
            $correction->review();
            $this->om->persist($correction);
        }

        $this->om->flush();
    }

    /**
     * The text comes from an AI which has read the answer of the student, it must never be used as raw HTML.
     */
    public static function toHtml(?string $text): string
    {
        $html = preg_replace('#`([^`]+)`#', '<code>$1</code>', htmlspecialchars((string) $text));

        return nl2br($html);
    }

    private function handleError(AiCorrection $correction, AiCorrectionException $e, string $model, string $effort): void
    {
        $error = mb_substr($e->getMessage(), 0, 500);

        if ($e->isRetryable() && $correction->getTries() < self::MAX_TRIES) {
            $this->update($correction, fn () => $correction->postpone($error, $e->getErrorCode()));

            $delay = $e->getRetryAfter() ?? self::RETRY_DELAY * 2 ** ($correction->getTries() - 1);
            $this->messageBus->dispatch(new CorrectAnswer($correction->getId(), $model, $effort), [new DelayStamp($delay * 1000)]);

            return;
        }

        $this->update($correction, fn () => $correction->fail($error, $e->getErrorCode()));
        $this->logger->error(sprintf('AI correction %s failed: %s', $correction->getUuid(), $error), ['exception' => $e]);
    }

    private function dispatch(AiCorrection $correction): void
    {
        $this->messageBus->dispatch(new CorrectAnswer(
            $correction->getId(),
            $this->config->getParameter('ai_correction.model'),
            $this->config->getParameter('ai_correction.effort')
        ));
    }

    private function update(AiCorrection $correction, callable $change): void
    {
        $change();

        $this->om->persist($correction);
        $this->om->flush();
    }
}
