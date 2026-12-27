<?php

namespace UJM\ExoBundle\Serializer\Item\Type;

use Claroline\AppBundle\API\Serializer\SerializerTrait;
use UJM\ExoBundle\Entity\ItemType\OpenQuestion;
use UJM\ExoBundle\Library\Options\Transfer;

class OpenQuestionSerializer
{
    use SerializerTrait;

    public function getName(): string
    {
        return 'exo_question_open';
    }

    public function serialize(OpenQuestion $openQuestion, array $options = []): array
    {
        $serialized = [
            'contentType' => $openQuestion->getContentType(),
            'maxLength' => $openQuestion->getAnswerMaxLength(),
            'aiCorrection' => [
                'mode' => $openQuestion->getAiMode(),
            ],
        ];

        if (in_array(Transfer::INCLUDE_SOLUTIONS, $options)) {
            $serialized['solutions'] = [];
            // ATTENTION: must be hidden to the students, see PaperManager::hideAiCriteria()
            $serialized['aiCorrection']['criteria'] = $openQuestion->getAiCriteria();
            $serialized['aiCorrection']['modelAnswer'] = $openQuestion->getAiModelAnswer();
        }

        return $serialized;
    }

    public function deserialize(array $data, ?OpenQuestion $openQuestion = null, array $options = []): OpenQuestion
    {
        if (empty($openQuestion)) {
            $openQuestion = new OpenQuestion();
        }
        $this->sipe('maxLength', 'setAnswerMaxLength', $data, $openQuestion);
        $this->sipe('contentType', 'setContentType', $data, $openQuestion);
        $this->sipe('aiCorrection.mode', 'setAiMode', $data, $openQuestion);
        $this->sipe('aiCorrection.criteria', 'setAiCriteria', $data, $openQuestion);
        $this->sipe('aiCorrection.modelAnswer', 'setAiModelAnswer', $data, $openQuestion);

        return $openQuestion;
    }
}
