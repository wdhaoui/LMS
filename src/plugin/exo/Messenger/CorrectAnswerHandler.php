<?php

namespace UJM\ExoBundle\Messenger;

use Claroline\AppBundle\Persistence\ObjectManager;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use UJM\ExoBundle\Entity\Attempt\AiCorrection;
use UJM\ExoBundle\Manager\AiCorrectionManager;
use UJM\ExoBundle\Messenger\Message\CorrectAnswer;

#[AsMessageHandler]
readonly class CorrectAnswerHandler
{
    public function __construct(
        private ObjectManager $om,
        private AiCorrectionManager $correctionManager
    ) {
    }

    public function __invoke(CorrectAnswer $message): void
    {
        $correction = $this->om->getRepository(AiCorrection::class)->find($message->getCorrectionId());
        if ($correction) {
            $this->correctionManager->process($correction, $message->getModel(), $message->getEffort());
        }
    }
}
