<?php

namespace UJM\ExoBundle\Entity\Attempt;

use Claroline\AppBundle\Entity\Identifier\Id;
use Claroline\AppBundle\Entity\Identifier\Uuid;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use UJM\ExoBundle\Library\Correction\AiCorrectionResult;
use UJM\ExoBundle\Library\Options\AiCorrectionMode;
use UJM\ExoBundle\Repository\AiCorrectionRepository;

/**
 * The correction of an answer by the AI.
 *
 * It is kept separated from the Answer, which only stores the final score and feedback,
 * in order to know what the AI has proposed and what has been decided by a teacher.
 */
#[ORM\Table(name: 'ujm_ai_correction')]
#[ORM\Index(name: 'ujm_ai_correction_status', columns: ['status'])]
#[ORM\Entity(repositoryClass: AiCorrectionRepository::class)]
class AiCorrection
{
    use Id;
    use Uuid;

    /** Waiting for the worker. */
    public const PENDING = 'pending';
    /** The worker is calling the AI. */
    public const PROCESSING = 'processing';
    /** There is a suggestion that a teacher must validate. */
    public const SUGGESTED = 'suggested';
    /** The score of the AI has been given to the student. */
    public const APPLIED = 'applied';
    /** A teacher has corrected the answer, with or without the help of the suggestion. */
    public const REVIEWED = 'reviewed';
    /** The AI was not able to correct the answer, a teacher must do it. */
    public const FAILED = 'failed';

    #[ORM\OneToOne(targetEntity: Answer::class)]
    #[ORM\JoinColumn(name: 'answer_id', nullable: false, unique: true, onDelete: 'CASCADE')]
    private Answer $answer;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $mode;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status = self::PENDING;

    /** Number of calls to the API since the last request. */
    #[ORM\Column(type: Types::INTEGER)]
    private int $tries = 0;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    private ?float $score = null;

    /** The message for the student (plain text). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedback = null;

    /** The explanation of the score, for the teacher only (plain text). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $justification = null;

    #[ORM\Column(name: 'needs_review', type: Types::BOOLEAN)]
    private bool $needsReview = false;

    #[ORM\Column(type: Types::STRING, nullable: true)]
    private ?string $model = null;

    #[ORM\Column(name: 'input_tokens', type: Types::INTEGER, nullable: true)]
    private ?int $inputTokens = null;

    #[ORM\Column(name: 'output_tokens', type: Types::INTEGER, nullable: true)]
    private ?int $outputTokens = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    /** The type of error (see AiCorrectionException). */
    #[ORM\Column(name: 'error_code', type: Types::STRING, length: 32, nullable: true)]
    private ?string $errorCode = null;

    #[ORM\Column(name: 'requested_at', type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $requestedAt;

    #[ORM\Column(name: 'corrected_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $correctedAt = null;

    public function __construct(Answer $answer, string $mode)
    {
        $this->refreshUuid();

        $this->answer = $answer;
        $this->mode = $mode;
        $this->requestedAt = new \DateTime();
    }

    public function getAnswer(): Answer
    {
        return $this->answer;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getTries(): int
    {
        return $this->tries;
    }

    public function getScore(): ?float
    {
        return $this->score;
    }

    public function getFeedback(): ?string
    {
        return $this->feedback;
    }

    public function getJustification(): ?string
    {
        return $this->justification;
    }

    public function needsReview(): bool
    {
        return $this->needsReview;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function getInputTokens(): ?int
    {
        return $this->inputTokens;
    }

    public function getOutputTokens(): ?int
    {
        return $this->outputTokens;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function getRequestedAt(): \DateTimeInterface
    {
        return $this->requestedAt;
    }

    public function getCorrectedAt(): ?\DateTimeInterface
    {
        return $this->correctedAt;
    }

    /**
     * Can the AI score be directly given to the student?
     */
    public function isApplicable(): bool
    {
        return AiCorrectionMode::AUTO === $this->mode && !$this->needsReview;
    }

    public function restart(): void
    {
        $this->status = self::PENDING;
        $this->tries = 0;
        $this->error = null;
        $this->errorCode = null;
        $this->requestedAt = new \DateTime();
    }

    public function process(): void
    {
        $this->status = self::PROCESSING;
        ++$this->tries;
    }

    /**
     * Puts the correction back in the queue after a temporary error.
     */
    public function postpone(string $error, string $errorCode): void
    {
        $this->errorCode = $errorCode;
        $this->status = self::PENDING;
        $this->error = $error;
    }

    public function fail(string $error, string $errorCode): void
    {
        $this->errorCode = $errorCode;
        $this->status = self::FAILED;
        $this->error = $error;
    }

    public function setResult(AiCorrectionResult $result): void
    {
        $this->score = $result->grade->score;
        $this->feedback = $result->grade->feedback;
        $this->justification = $result->grade->justification;
        $this->needsReview = $result->grade->needsReview;
        $this->model = $result->model;
        $this->inputTokens = $result->inputTokens;
        $this->outputTokens = $result->outputTokens;
        $this->error = null;
        $this->errorCode = null;
        $this->correctedAt = new \DateTime();
        $this->status = self::SUGGESTED;
    }

    public function apply(): void
    {
        $this->status = self::APPLIED;
    }

    public function review(): void
    {
        $this->status = self::REVIEWED;
    }
}
