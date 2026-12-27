<?php

namespace UJM\ExoBundle\Messenger\Message;

use Claroline\AppBundle\Messenger\Message\AsyncLowMessageInterface;

/**
 * Sent when an answer must be corrected by the AI.
 * It uses the low priority queue because the API may need a minute to answer.
 */
final readonly class CorrectAnswer implements AsyncLowMessageInterface
{
    public function __construct(
        private int $correctionId,
        // the worker does not see the changes of the platform config until its next restart
        private string $model,
        private string $effort
    ) {
    }

    public function getCorrectionId(): int
    {
        return $this->correctionId;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getEffort(): string
    {
        return $this->effort;
    }
}
