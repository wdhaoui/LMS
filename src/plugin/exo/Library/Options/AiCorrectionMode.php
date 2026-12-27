<?php

namespace UJM\ExoBundle\Library\Options;

final class AiCorrectionMode
{
    /** The answers are only corrected by a teacher. */
    public const NONE = 'none';

    /** The AI suggests a score and a feedback, a teacher has to validate them. */
    public const SUGGESTION = 'suggestion';

    /** The score of the AI is directly applied, except if it asks for a human review. */
    public const AUTO = 'auto';
}
