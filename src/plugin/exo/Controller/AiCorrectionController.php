<?php

namespace UJM\ExoBundle\Controller;

use Claroline\AppBundle\Controller\RequestDecoderTrait;
use Claroline\AppBundle\Persistence\ObjectManager;
use Claroline\CoreBundle\Component\Context\AdministrationContext;
use Claroline\CoreBundle\Library\Configuration\PlatformConfigurationHandler;
use Claroline\CoreBundle\Manager\Tool\ToolManager;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use UJM\ExoBundle\Entity\Attempt\AiCorrection;
use UJM\ExoBundle\Library\Correction\AiCorrectionException;
use UJM\ExoBundle\Library\Correction\AiCorrector;
use UJM\ExoBundle\Manager\AiCorrectionManager;

#[Route(path: '/ai_correction')]
class AiCorrectionController
{
    use RequestDecoderTrait;

    private const EFFORTS = ['low', 'medium', 'high'];

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly ObjectManager $om,
        private readonly PlatformConfigurationHandler $config,
        private readonly ToolManager $toolManager,
        private readonly AiCorrector $corrector,
        private readonly AiCorrectionManager $correctionManager
    ) {
    }

    #[Route(path: '/parameters', name: 'apiv2_ai_correction_parameters', methods: ['GET'])]
    public function getParametersAction(): JsonResponse
    {
        $this->checkAdminAccess();

        return new JsonResponse($this->serializeParameters());
    }

    #[Route(path: '/parameters', name: 'apiv2_ai_correction_parameters_update', methods: ['PUT'])]
    public function updateParametersAction(Request $request): JsonResponse
    {
        $this->checkAdminAccess();

        $data = $this->decodeRequest($request);

        [$model, $effort] = $this->getModel($data);
        if (!$model) {
            return new JsonResponse([['path' => '', 'message' => 'Invalid model or effort']], 422);
        }

        $this->config->setParameter('ai_correction', [
            'enabled' => !empty($data['enabled']),
            'model' => $model,
            'effort' => $effort,
        ]);

        return new JsonResponse($this->serializeParameters());
    }

    /**
     * Calls the API with the submitted model (it may not be saved yet).
     */
    #[Route(path: '/test', name: 'apiv2_ai_correction_test', methods: ['POST'])]
    public function testAction(Request $request): JsonResponse
    {
        $this->checkAdminAccess();

        [$model, $effort] = $this->getModel($this->decodeRequest($request));
        if (!$model) {
            return new JsonResponse(['success' => false, 'errorCode' => AiCorrectionException::UNKNOWN_MODEL]);
        }

        try {
            $this->corrector->test($model, $effort);
        } catch (AiCorrectionException $e) {
            return new JsonResponse(['success' => false, 'errorCode' => $e->getErrorCode(), 'error' => $e->getMessage()]);
        }

        return new JsonResponse(['success' => true]);
    }

    #[Route(path: '/{id}/restart', name: 'apiv2_ai_correction_restart', methods: ['PUT'])]
    public function restartAction(#[MapEntity(mapping: ['id' => 'uuid'])] AiCorrection $correction): JsonResponse
    {
        $exercise = $correction->getAnswer()->getPaper()->getExercise();
        if (!$this->authorization->isGranted('FOLLOW', $exercise->getResourceNode())) {
            throw new AccessDeniedException();
        }

        $this->correctionManager->restart($correction);

        return new JsonResponse(['status' => $correction->getStatus()]);
    }

    /**
     * @return array{?string, ?string} the model and the effort, or null if they are not valid
     */
    private function getModel(?array $data): array
    {
        $model = trim((string) ($data['model'] ?? ''));
        $effort = $data['effort'] ?? null;
        if (!str_starts_with($model, 'claude-') || !in_array($effort, self::EFFORTS, true)) {
            return [null, null];
        }

        return [$model, $effort];
    }

    private function serializeParameters(): array
    {
        return array_merge($this->config->getParameter('ai_correction', false), [
            // the key itself is never sent
            'configured' => $this->corrector->isConfigured(),
            'statistics' => $this->om->getRepository(AiCorrection::class)->getStatistics(),
        ]);
    }

    private function checkAdminAccess(): void
    {
        $tool = $this->toolManager->getOrderedTool('integration', AdministrationContext::getName());
        if (is_null($tool) || !$this->authorization->isGranted('OPEN', $tool)) {
            throw new AccessDeniedException();
        }
    }
}
