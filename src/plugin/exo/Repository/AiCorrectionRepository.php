<?php

namespace UJM\ExoBundle\Repository;

use Doctrine\ORM\EntityRepository;
use UJM\ExoBundle\Entity\Attempt\AiCorrection;
use UJM\ExoBundle\Entity\Attempt\Paper;
use UJM\ExoBundle\Entity\Exercise;

class AiCorrectionRepository extends EntityRepository
{
    /**
     * @return array<int, AiCorrection> the corrections, indexed by answer id
     */
    public function findByPaper(Paper $paper): array
    {
        return $this->indexByAnswer($this->createQueryBuilder('c')
            ->addSelect('a')
            ->join('c.answer', 'a')
            ->where('a.paper = :paper')
            ->setParameter('paper', $paper)
            ->getQuery()
            ->getResult());
    }

    /**
     * @return array<int, AiCorrection> the corrections not checked by a teacher, indexed by answer id
     */
    public function findToReview(Exercise $exercise): array
    {
        return $this->indexByAnswer($this->createQueryBuilder('c')
            ->addSelect('a', 'p')
            ->join('c.answer', 'a')
            ->join('a.paper', 'p')
            ->where('p.exercise = :exercise')
            ->andWhere('c.status != :reviewed')
            ->orderBy('p.start', 'ASC')
            ->setParameter('exercise', $exercise)
            ->setParameter('reviewed', AiCorrection::REVIEWED)
            ->getQuery()
            ->getResult());
    }

    /**
     * @param string[] $answerIds the UUIDs of the answers
     *
     * @return AiCorrection[]
     */
    public function findByAnswers(array $answerIds): array
    {
        return $this->createQueryBuilder('c')
            ->join('c.answer', 'a')
            ->where('a.uuid IN (:ids)')
            ->setParameter('ids', $answerIds)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<array{status: string, total: int, inputTokens: ?int, outputTokens: ?int}>
     */
    public function getStatistics(): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.status, COUNT(c.id) AS total, SUM(c.inputTokens) AS inputTokens, SUM(c.outputTokens) AS outputTokens')
            ->groupBy('c.status')
            ->getQuery()
            ->getArrayResult();
    }

    private function indexByAnswer(array $corrections): array
    {
        $indexed = [];
        foreach ($corrections as $correction) {
            $indexed[$correction->getAnswer()->getId()] = $correction;
        }

        return $indexed;
    }
}
