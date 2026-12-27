<?php

/*
 * This file is part of the Claroline Connect package.
 *
 * (c) Claroline Consortium <consortium@claroline.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Claroline\DevBundle\Command;

use Claroline\AppBundle\API\Crud;
use Claroline\AppBundle\API\Options;
use Claroline\AppBundle\API\SerializerProvider;
use Claroline\AppBundle\Persistence\ObjectManager;
use Claroline\AuthenticationBundle\Security\Authentication\Authenticator;
use Claroline\CoreBundle\Component\Context\DesktopContext;
use Claroline\CoreBundle\Entity\Resource\AbstractResource;
use Claroline\CoreBundle\Entity\Resource\ResourceNode;
use Claroline\CoreBundle\Entity\User;
use Claroline\CoreBundle\Entity\Workspace\Workspace;
use Claroline\CoreBundle\Manager\ResourceManager;
use Claroline\CoreBundle\Manager\RoleManager;
use Claroline\CoreBundle\Manager\Tool\ToolManager;
use Claroline\CoreBundle\Manager\UserManager;
use Claroline\CoreBundle\Manager\Workspace\WorkspaceManager;
use Claroline\CoreBundle\Security\PlatformRoles;
use Claroline\EvaluationBundle\Entity\Sequence\Sequence;
use Claroline\EvaluationBundle\Manager\SequenceEvaluationManager;
use Icap\LessonBundle\Entity\Lesson;
use Icap\LessonBundle\Manager\ChapterManager;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Loads a demo course with its final exam and a student account (only available in dev and test environments).
 */
class LoadFixturesCommand extends Command
{
    private const FIXTURES_DIR = __DIR__.'/../Resources/fixtures/cours-php';
    private const DESKTOP_TOOLS = ['workspaces', 'progression'];

    public function __construct(
        private readonly ObjectManager $om,
        private readonly Crud $crud,
        private readonly SerializerProvider $serializer,
        private readonly WorkspaceManager $workspaceManager,
        private readonly ResourceManager $resourceManager,
        private readonly RoleManager $roleManager,
        private readonly UserManager $userManager,
        private readonly ToolManager $toolManager,
        private readonly Authenticator $authenticator,
        private readonly ChapterManager $chapterManager,
        private readonly SequenceEvaluationManager $sequenceEvaluationManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Loads the demo data: a PHP course, its final exam and a student account.')
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Deletes the demo course, with the results of the users, before loading it again.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $course = require self::FIXTURES_DIR.'/course.php';

        $workspace = $this->om->getRepository(Workspace::class)->findOneBy(['code' => $course['code']]);
        if ($workspace) {
            if (!$input->getOption('reset')) {
                if ($this->addWorkshop($workspace, $course)) {
                    $io->success(sprintf('The course "%s" already exists, only the workshop "%s" has been added.', $course['code'], $course['workshop']['title']));
                } else {
                    $io->warning(sprintf('The course "%s" already exists, nothing to do. Use --reset to create it again.', $course['code']));
                }

                return Command::SUCCESS;
            }

            $io->text('Deleting the existing course...');
            $this->deleteCourse($workspace);
        }

        $io->text('Creating the workspace and the student...');
        $workspace = $this->createWorkspace($course);
        $student = $this->getStudent($course['student']);
        $this->openDesktop();
        $this->workspaceManager->registerUsers([$student], $workspace, null, [Crud::NO_PERMISSIONS]);

        /** @var ResourceNode $root */
        $root = $this->resourceManager->getWorkspaceRoot($workspace);

        $steps = [];
        foreach ($course['lessons'] as $lesson) {
            $io->text(sprintf('Creating the lesson "%s"...', $lesson['title']));
            $steps[] = $this->getStepData($this->createLesson($root, $lesson), $lesson['description']);
        }

        $io->text(sprintf('Creating the workshop "%s"...', $course['workshop']['title']));
        $steps[] = $this->getStepData($this->createWorkshop($root, $course['workshop']), $course['workshop']['description'], false, false);

        $io->text(sprintf('Creating the exam "%s"...', $course['exam']['title']));
        $steps[] = $this->getStepData($this->createExam($root, $course['exam']), $course['exam']['description'], true);

        $io->text('Creating the learning path...');
        $sequence = $this->createSequence($workspace, $course, $steps);
        $this->sequenceEvaluationManager->initializeEvaluations($sequence);

        $io->success(sprintf('Demo course loaded. Student account: %s / %s', $course['student']['username'], $course['student']['plainPassword']));

        return Command::SUCCESS;
    }

    private function deleteCourse(Workspace $workspace): void
    {
        $sequences = $this->om->getRepository(Sequence::class)->findBy(['workspace' => $workspace]);
        foreach ($sequences as $sequence) {
            $this->crud->delete($sequence, [Crud::NO_PERMISSIONS]);
        }

        $this->crud->delete($workspace, [Crud::NO_PERMISSIONS]);

        // forgets the deleted entities, otherwise some of them are persisted again with the new course.
        // This also detaches the user of the token, so we need to reload it.
        $this->om->clear();
        $this->authenticator->createAdminToken($this->userManager->getDefaultClarolineAdmin());
    }

    private function createWorkspace(array $course): Workspace
    {
        /** @var Workspace $workspace */
        $workspace = $this->crud->create(Workspace::class, [
            'name' => $course['name'],
            'code' => $course['code'],
            'model' => ['id' => $this->workspaceManager->getDefaultModel()->getUuid()],
            'meta' => ['description' => $course['description']],
            // directly opens the learning path
            'opening' => ['type' => 'tool', 'target' => 'progression'],
            'restrictions' => ['hidden' => false],
        ], [Crud::NO_PERMISSIONS]);

        // the creation from a model may suffix the code and does not set the default role
        $workspace->setCode($course['code']);
        $workspace->setDefaultRole($this->roleManager->getCollaboratorRole($workspace));

        $this->om->persist($workspace);
        $this->om->flush();

        return $workspace;
    }

    private function getStudent(array $data): User
    {
        $student = $this->om->getRepository(User::class)->findOneBy(['username' => $data['username']]);

        return $student ?? $this->crud->create(User::class, array_merge($data, [
            'meta' => ['mailValidated' => true, 'acceptedTerms' => true],
        ]), [Crud::NO_PERMISSIONS, Options::NO_EMAIL]);
    }

    /**
     * On a new platform, only the administrators have access to the desktop tools.
     * Without them, the student gets an empty page after the login.
     */
    private function openDesktop(): void
    {
        $role = $this->roleManager->getRoleByName(PlatformRoles::USER);
        foreach (self::DESKTOP_TOOLS as $toolName) {
            $tool = $this->toolManager->getOrderedTool($toolName, DesktopContext::getName());
            if ($tool && empty(array_filter($this->toolManager->getPermissions($tool, $role)))) {
                $this->toolManager->setPermissions(['open' => true], $tool, $role);
            }
        }
    }

    private function createLesson(ResourceNode $root, array $lesson): AbstractResource
    {
        /** @var Lesson $resource */
        $resource = $this->createResource($root, 'icap_lesson', $lesson, [
            'display' => ['showOverview' => false, 'showSummary' => true, 'navigation' => true],
        ]);

        foreach ($this->parseChapters(file_get_contents(self::FIXTURES_DIR.'/'.$lesson['file'])) as $title => $content) {
            $this->chapterManager->createChapter($resource, [
                'title' => $title,
                'contentRaw' => $content,
                'meta' => ['published' => true],
            ], null, [Crud::NO_PERMISSIONS]);
        }

        return $resource;
    }

    private function createExam(ResourceNode $root, array $exam): AbstractResource
    {
        $steps = [];
        foreach ($exam['questions'] as $index => $question) {
            $steps[] = [
                'id' => Uuid::uuid4()->toString(),
                'title' => sprintf('Question %d', $index + 1),
                'items' => [$this->getQuestionData($question)],
            ];
        }

        return $this->createResource($root, 'ujm_exercise', $exam, [
            'description' => $exam['description'],
            'score' => ['type' => 'sum'],
            'parameters' => [
                'type' => 'summative',
                'maxAttempts' => $exam['maxAttempts'],
                'successScore' => $exam['successScore'],
                'successMessage' => $exam['successMessage'],
                'failureMessage' => $exam['failureMessage'],
                'hasExpectedAnswers' => true,
                'mandatoryQuestions' => false,
                'showOverview' => true,
                'showEndPage' => true,
                'showEndConfirm' => true,
                'showFeedback' => false,
                'endMessage' => $exam['endMessage'],
                'endNavigation' => true,
                'showFullCorrection' => true,
                'showCorrectionAt' => 'validation',
                'showScoreAt' => 'validation',
                'progressionDisplayed' => true,
            ],
            'steps' => $steps,
        ]);
    }

    /**
     * Adds the workshop to a course created before it existed. Nothing is deleted.
     */
    private function addWorkshop(Workspace $workspace, array $course): bool
    {
        $existing = $this->om->getRepository(ResourceNode::class)->findOneBy([
            'workspace' => $workspace,
            'name' => $course['workshop']['title'],
        ]);
        if ($existing) {
            return false;
        }

        $resource = $this->createWorkshop($this->resourceManager->getWorkspaceRoot($workspace), $course['workshop']);

        $sequence = $this->om->getRepository(Sequence::class)->findOneBy(['workspace' => $workspace, 'code' => $course['code']]);
        if ($sequence) {
            // just before the exam
            $steps = $this->serializer->serialize($sequence)['steps'];
            array_splice($steps, -1, 0, [$this->getStepData($resource, $course['workshop']['description'], false, false)]);

            $this->crud->update($sequence, ['steps' => $steps], [Crud::NO_PERMISSIONS]);
        }

        return true;
    }

    /**
     * Creates a quiz with open questions corrected by the AI.
     */
    private function createWorkshop(ResourceNode $root, array $workshop): AbstractResource
    {
        $steps = [];
        foreach ($workshop['questions'] as $index => $question) {
            $content = '<p>'.$this->formatText($question['content']).'</p>';
            if (!empty($question['code'])) {
                $content .= '<pre><code>'.htmlspecialchars($question['code']).'</code></pre>';
            }

            $steps[] = [
                'id' => Uuid::uuid4()->toString(),
                'title' => sprintf('Exercice %d', $index + 1),
                'items' => [[
                    'id' => Uuid::uuid4()->toString(),
                    'type' => 'application/x.open+json',
                    'title' => $question['title'],
                    'content' => $content,
                    'hasExpectedAnswers' => true,
                    'score' => ['type' => 'manual', 'max' => $question['score']],
                    'contentType' => $question['contentType'],
                    'maxLength' => 0,
                    'solutions' => [],
                    'aiCorrection' => [
                        'mode' => $question['mode'],
                        'criteria' => $question['criteria'],
                        'modelAnswer' => $question['modelAnswer'],
                    ],
                ]],
            ];
        }

        return $this->createResource($root, 'ujm_exercise', $workshop, [
            'description' => $workshop['description'],
            'score' => ['type' => 'sum'],
            'parameters' => [
                'type' => 'formative',
                'maxAttempts' => 0,
                'hasExpectedAnswers' => true,
                'mandatoryQuestions' => false,
                'showOverview' => true,
                'showEndPage' => true,
                'showEndConfirm' => true,
                'showFeedback' => false,
                'endMessage' => $workshop['endMessage'],
                'endNavigation' => true,
                'showFullCorrection' => true,
                'showCorrectionAt' => 'validation',
                'showScoreAt' => 'validation',
                'progressionDisplayed' => true,
            ],
            'steps' => $steps,
        ]);
    }

    private function getQuestionData(array $question): array
    {
        $expected = count(array_filter(array_column($question['choices'], 1)));

        $choices = [];
        $solutions = [];
        foreach ($question['choices'] as [$text, $isExpected]) {
            $id = Uuid::uuid4()->toString();
            $choices[] = ['id' => $id, 'type' => 'text/html', 'data' => $this->formatText($text)];

            // each question is worth 1 point, wrong choices are only penalized when several ones can be checked
            $wrongScore = $expected > 1 ? -1 / $expected : 0;
            $solutions[] = ['id' => $id, 'score' => $isExpected ? 1 / $expected : $wrongScore];
        }

        return [
            'id' => Uuid::uuid4()->toString(),
            'type' => 'application/x.choice+json',
            'title' => $question['title'],
            'content' => '<p>'.$this->formatText($question['content']).'</p>',
            'feedback' => '<p>'.$this->formatText($question['feedback']).'</p>',
            'hasExpectedAnswers' => true,
            'score' => ['type' => 'sum'],
            'random' => true,
            'multiple' => $expected > 1,
            'numbering' => 'none',
            'direction' => 'vertical',
            'choices' => $choices,
            'solutions' => $solutions,
        ];
    }

    private function createResource(ResourceNode $root, string $type, array $data, array $resourceData): AbstractResource
    {
        return $this->resourceManager->createResource($root, [
            'resourceNode' => [
                'name' => $data['title'],
                'estimatedDuration' => $data['duration'],
                'meta' => [
                    'type' => $type,
                    'published' => true,
                    'description' => strip_tags($data['description']),
                ],
            ],
            'resource' => $resourceData,
        ]);
    }

    private function getStepData(AbstractResource $resource, string $description, bool $scored = false, bool $required = true): array
    {
        return [
            'id' => Uuid::uuid4()->toString(),
            'title' => $resource->getResourceNode()->getName(),
            'description' => $description,
            'primaryResource' => ['id' => $resource->getResourceNode()->getUuid()],
            'evaluation' => ['required' => $required, 'scored' => $scored],
        ];
    }

    private function createSequence(Workspace $workspace, array $course, array $steps): Sequence
    {
        return $this->crud->create(Sequence::class, [
            'name' => $course['name'],
            'code' => $course['code'],
            'workspace' => ['id' => $workspace->getUuid()],
            'meta' => ['published' => true, 'description' => $course['description']],
            'objective' => $course['objective'],
            'display' => ['showScore' => true],
            'estimatedDuration' => array_sum(array_column($course['lessons'], 'duration')) + $course['workshop']['duration'] + $course['exam']['duration'],
            'evaluation' => [
                'certified' => true,
                'successCondition' => ['score' => $course['exam']['successScore']],
            ],
            'steps' => $steps,
            'assignments' => [[
                'role' => ['id' => $workspace->getDefaultRole()->getUuid()],
                'required' => true,
                'scored' => true,
            ]],
        ], [Crud::NO_PERMISSIONS]);
    }

    /**
     * Splits a lesson file into chapters.
     *
     * @return array<string, string> the content of the chapters, indexed by title
     */
    private function parseChapters(string $html): array
    {
        $html = preg_replace_callback('#<pre>(.*?)</pre>#s', function (array $matches): string {
            return '<pre><code>'.htmlspecialchars($matches[1]).'</code></pre>';
        }, $html);

        $parts = preg_split('#<h1>(.*?)</h1>#', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        $chapters = [];
        foreach (array_chunk($parts, 2) as [$title, $content]) {
            $chapters[$title] = trim($content);
        }

        return $chapters;
    }

    /**
     * Converts a plain text with `code` parts to HTML.
     */
    private function formatText(string $text): string
    {
        return preg_replace('#`([^`]+)`#', '<code>$1</code>', htmlspecialchars($text, ENT_NOQUOTES));
    }
}
