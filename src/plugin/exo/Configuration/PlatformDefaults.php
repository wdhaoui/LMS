<?php

namespace UJM\ExoBundle\Configuration;

use Claroline\CoreBundle\Library\Configuration\ParameterProviderInterface;

class PlatformDefaults implements ParameterProviderInterface
{
    public function getDefaultParameters(): array
    {
        return [
            // The API key is not here on purpose, it is only read from the ANTHROPIC_API_KEY env var
            'ai_correction' => [
                'enabled' => true,
                'model' => 'claude-opus-5-6',
                'effort' => 'medium',
            ],
        ];
    }
}
