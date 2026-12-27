<?php

namespace UJM\ExoBundle\Library\Correction;

final readonly class AiCorrectionResult
{
    public function __construct(
        public AiGrade $grade,
        public ?string $model = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null
    ) {
    }
}
