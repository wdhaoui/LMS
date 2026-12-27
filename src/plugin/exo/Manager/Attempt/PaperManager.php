<?php

namespace UJM\ExoBundle\Manager\Attempt;

use Claroline\AppBundle\API\Crud;
use Claroline\AppBundle\Persistence\ObjectManager;
use Claroline\CoreBundle\Entity\User;
use Claroline\EvaluationBundle\Entity\UserEvaluation\ResourceAttempt;
use Claroline\EvaluationBundle\Library\EvaluationStatus;
use Claroline\EvaluationBundle\Manager\ResourceEvaluationManager;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use UJM\ExoBundle\Entity\Attempt\AiCorrection;
use UJM\ExoBundle\Entity\Attempt\Answer;
use UJM\ExoBundle\Entity\Attempt\Paper;
use UJM\ExoBundle\Entity\Exercise;
use UJM\ExoBundle\Library\Attempt\CorrectedAnswer;
use UJM\ExoBundle\Library\Attempt\GenericScore;
use UJM\ExoBundle\Library\Options\ShowCorrectionAt;
use UJM\ExoBundle\Library\Options\ShowScoreAt;
use UJM\ExoBundle\Library\Options\Transfer;
use UJM\ExoBundle\Manager\Item\ItemManager;
use UJM\ExoBundle\Repository\PaperRepository;
use UJM\ExoBundle\Serializer\Attempt\PaperSerializer;

class PaperManager
{
    private PaperRepository $repository;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly ObjectManager $om,
        private readonly Crud $crud,
        private readonly PaperSerializer $serializer,
        private readonly ItemManager $itemManager,
        private readonly ScoreManager $scoreManager,
        private readonly ResourceEvaluationManager $resourceEvalManager
    ) {
        $this->repository = $om->getRepository(Paper::class);
    }

    /**
     * Serializes a user paper.
     */
    public function serialize(Paper $paper, array $options = []): array
    {
        $isAdmin = $this->authorization->isGranted('ADMINISTRATE', $paper->getExercise()->getResourceNode())
            || $this->authorization->isGranted('FOLLOW', $paper->getExercise()->getResourceNode());

        // Adds user score if available and the method options do not already request it
        if (!in_array(Transfer::INCLUDE_USER_SCORE, $options)
            && ($isAdmin || $this->isScoreAvailable($paper->getExercise(), $paper))) {
            $options[] = Transfer::INCLUDE_USER_SCORE;
        }

        $serialized = $this->serializer->serialize($paper, $options);

        if (!empty($serialized['answers'])) {
            $serialized['answers'] = $this->addAiCorrections($paper, $serialized['answers']);
        }

        if (!$isAdmin && !empty($serialized['structure']['steps'])) {
            $serialized['structure']['steps'] = self::hideAiCriteria($serialized['structure']['steps']);
        }

        return $serialized;
    }

    /**
     * Removes the grading criteria of the AI from serialized steps, they must never be sent to the students.
     */
    public static function hideAiCriteria(array $steps): array
    {
        foreach ($steps as $stepIndex => $step) {
            foreach ($step['items'] ?? [] as $itemIndex => $item) {
                unset(
                    $steps[$stepIndex]['items'][$itemIndex]['aiCorrection']['criteria'],
                    $steps[$stepIndex]['items'][$itemIndex]['aiCorrection']['modelAnswer']
                );
            }
        }

        return $steps;
    }

    /**
     * Tells which answers are corrected (or are about to be) by the AI.
     */
    private function addAiCorrections(Paper $paper, array $answers): array
    {
        $statuses = [];
        foreach ($this->om->getRepository(AiCorrection::class)->findByPaper($paper) as $correction) {
            $statuses[$correction->getAnswer()->getUuid()] = $correction->getStatus();
        }

        return array_map(function (array $answer) use ($statuses) {
            if (isset($statuses[$answer['id']])) {
                $answer['aiCorrection'] = ['status' => $statuses[$answer['id']]];
            }

            return $answer;
        }, $answers);
    }

    /**
     * Calculates the score of a Paper.
     */
    public function calculateScore(Paper $paper): ?float
    {
        $structure = $paper->getStructure(true);

        if (isset($structure['parameters']) && $structure['parameters']['hasExpectedAnswers']) {
            // load all answers submitted for the paper
            /** @var Answer[] $answers */
            $answers = $this->om->getRepository(Answer::class)->findBy([
                'paper' => $paper,
            ]);

            $corrected = new CorrectedAnswer();

            foreach ($structure['steps'] as $step) {
                foreach ($step['items'] as $itemData) {
                    $itemAnswer = null;

                    if (1 === preg_match('#^application\/x\.[^/]+\+json$#', $itemData['type'])) {
                        $item = $this->itemManager->deserialize($itemData);
                        if ($item->hasExpectedAnswers()) {
                            $itemTotal = $this->itemManager->calculateTotal($item);
                            if ($itemTotal) {
                                // no need to process item if there is no score
                                // search for a submitted answer for the question
                                foreach ($answers as $answer) {
                                    if ($answer->getQuestionId() === $item->getUuid()) {
                                        $itemAnswer = $answer;
                                        break; // stop searching
                                    }
                                }

                                if (!$itemAnswer) {
                                    $corrected->addMissing(new GenericScore($itemTotal));
                                } elseif (!is_null($itemAnswer->getScore())) {
                                    // get the answer score without hints
                                    // this is required to check if the item has been correctly answered
                                    // we don't want the use of a hint with penalty mark the question has incorrect
                                    // because this is how it works in item scores
                                    $itemScore = $this->itemManager->calculateScore($item, $itemAnswer, false);
                                    if ($itemTotal === $itemScore) {
                                        // item is fully correct
                                        $corrected->addExpected(new GenericScore($itemAnswer->getScore()));
                                    } else {
                                        $corrected->addUnexpected(new GenericScore($itemAnswer->getScore()));

                                        // this may be problematic there will be score "rules" (item will be counted in 2 times)
                                        $corrected->addMissing(new GenericScore($itemTotal));
                                    }
                                }
                            }
                        }
                    }
                }
            }

            $score = $this->scoreManager->calculate($structure['score'], $corrected);
            if (0 > $score) {
                $score = 0;
            }

            return $score;
        }

        return null;
    }

    /**
     * Calculates the total score of a Paper.
     */
    public function calculateTotal(Paper $paper): ?float
    {
        $structure = $paper->getStructure(true);

        if (isset($structure['parameters']) && $structure['parameters']['hasExpectedAnswers']) {
            $items = [];
            foreach ($structure['steps'] as $step) {
                foreach ($step['items'] as $itemData) {
                    if (1 === preg_match('#^application\/x\.[^/]+\+json$#', $itemData['type'])) {
                        $item = $this->itemManager->deserialize($itemData);
                        $itemTotal = $this->itemManager->calculateTotal($item);
                        if ($itemTotal) {
                            $items[] = new GenericScore($itemTotal);
                        }
                    }
                }
            }

            return $this->scoreManager->calculateTotal($structure['score'], $items, $items);
        }

        return null;
    }

    /**
     * Deletes some papers.
     *
     * @param Paper[] $papers
     */
    public function delete(array $papers): void
    {
        foreach ($papers as $paper) {
            $resourceAttempt = $this->repository->getPaperAttempt($paper);

            $this->om->remove($paper);
            if ($resourceAttempt) {
                $this->crud->delete($resourceAttempt, [Crud::NO_PERMISSIONS]);
            }
        }

        $this->om->flush();
    }

    /**
     * Returns the number of papers already done for a given exercise.
     */
    public function countExercisePapers(Exercise $exercise): int
    {
        return $this->repository->countExercisePapers($exercise);
    }

    /**
     * Returns the number of different registered users that have passed a given exercise.
     */
    public function countUsersPapers(Exercise $exercise): int
    {
        return $this->repository->countUsersPapers($exercise);
    }

    /**
     * Returns the number of different anonymous users that have passed a given exercise.
     */
    public function countAnonymousPapers(Exercise $exercise): int
    {
        return $this->repository->countAnonymousPapers($exercise);
    }

    /**
     * Check if the solution of the Paper is available to User.
     */
    public function isSolutionAvailable(Exercise $exercise, Paper $paper): bool
    {
        $correctionMode = $exercise->getCorrectionMode();
        switch ($correctionMode) {
            case ShowCorrectionAt::AFTER_END:
                $available = !empty($paper->getEnd());
                break;

            case ShowCorrectionAt::AFTER_LAST_ATTEMPT:
                $available = 0 === $exercise->getMaxAttempts() || $paper->getNumber() === $exercise->getMaxAttempts();
                break;

            case ShowCorrectionAt::AFTER_DATE:
                $now = new \DateTime();
                $available = empty($exercise->getDateCorrection()) || $now >= $exercise->getDateCorrection();
                break;

            case ShowCorrectionAt::NEVER:
            default:
                $available = false;
                break;
        }

        return $available;
    }

    /**
     * Check if the score of the Paper is available to User.
     */
    public function isScoreAvailable(Exercise $exercise, Paper $paper): bool
    {
        $markMode = $exercise->getMarkMode();
        switch ($markMode) {
            case ShowScoreAt::AFTER_END:
                $available = !empty($paper->getEnd());
                break;
            case ShowScoreAt::NEVER:
                $available = false;
                break;
            case ShowScoreAt::WITH_CORRECTION:
            default:
                $available = $this->isSolutionAvailable($exercise, $paper);
                break;
        }

        return $available;
    }

    /**
     * Creates a ResourceEvaluation for the attempt.
     */
    public function generateResourceEvaluation(Paper $paper, bool $finished): ResourceAttempt
    {
        $score = $this->calculateScore($paper);
        $data = [
            'paper' => [
                'id' => $paper->getId(),
                'uuid' => $paper->getUuid(),
            ],
        ];

        $status = $finished ? $this->getEvaluationStatus($paper, $score) : EvaluationStatus::INCOMPLETE;

        $nbQuestions = 0;
        $structure = $paper->getStructure(true);
        if (isset($structure['steps'])) {
            foreach ($structure['steps'] as $step) {
                $nbQuestions += count(array_filter($step['items'], function (array $item) {
                    // / only get answerable items
                    return $this->itemManager->isQuestionType($item['type']);
                }));
            }
        }

        $nbAnswers = 0;
        if ($nbQuestions) {
            foreach ($paper->getAnswers() as $answer) {
                if (!is_null($answer->getData())) {
                    ++$nbAnswers;
                }
            }
        }

        return $this->resourceEvalManager->createAttempt(
            $paper->getExercise()->getResourceNode(),
            $paper->getUser(),
            [
                'status' => $status,
                'score' => $score,
                'scoreMax' => $paper->getTotal(),
                'progression' => $nbQuestions ? ($nbAnswers / $nbQuestions) * 100 : $nbAnswers,
                'data' => $data,
            ]
        );
    }

    /**
     * Updates the evaluation of the user once new answers have been corrected.
     */
    public function updateResourceEvaluation(Paper $paper): void
    {
        $attempt = $this->repository->getPaperAttempt($paper);
        if (!$attempt || !$paper->getEnd() || $paper->isInterrupted()) {
            return;
        }

        $this->resourceEvalManager->updateAttempt($attempt, [
            'status' => $this->getEvaluationStatus($paper, $paper->getScore()),
            'score' => $paper->getScore(),
            'scoreMax' => $paper->getTotal(),
        ]);
    }

    private function getEvaluationStatus(Paper $paper, ?float $score): string
    {
        $successScore = $paper->getExercise()->getSuccessScore();
        if (is_null($successScore) || empty($paper->getTotal())) {
            return EvaluationStatus::COMPLETED;
        }

        if (($score / $paper->getTotal()) * 100 >= $successScore) {
            return EvaluationStatus::PASSED;
        }

        // do not announce a failure while some points can still be earned
        return $this->hasAnswersToCorrect($paper) ? EvaluationStatus::COMPLETED : EvaluationStatus::FAILED;
    }

    private function hasAnswersToCorrect(Paper $paper): bool
    {
        foreach ($paper->getAnswers() as $answer) {
            if (null === $answer->getScore() && !empty($answer->getData())) {
                $question = $paper->getQuestion($answer->getQuestionId());
                if (!empty($question['hasExpectedAnswers']) && 'manual' === ($question['score']['type'] ?? null)) {
                    return true;
                }
            }
        }

        return false;
    }
}
