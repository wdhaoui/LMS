<?php

namespace UJM\ExoBundle\Library\Correction;

use Symfony\AI\Platform\Contract\JsonSchema\Attribute\Schema;

/**
 * The structured output expected from the AI.
 * The justification comes first on purpose: the AI has to analyse the answer before giving a score.
 */
final class AiGrade
{
    public function __construct(
        #[Schema(description: 'Private note for the teacher: how each grading criterion is met or not, with the points given.')]
        public readonly string $justification,
        #[Schema(description: 'The number of points given to the answer, between 0 and maxScore.')]
        public readonly float $score,
        #[Schema(description: 'Short and constructive message for the student, in plain text, with code between backquotes.')]
        public readonly string $feedback,
        #[Schema(description: 'True if a teacher must check this correction.')]
        public readonly bool $needsReview,
    ) {
    }
}
