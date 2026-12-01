<?php

declare(strict_types=1);

namespace App\Activities\Presentation\Http\Controller;

use App\Activities\Application\Service\ActivityAccessPolicy;
use App\Activities\Application\Service\ActivitySeriesWithOccurrences;
use App\Activities\Application\UseCase\CancelActivitySeries\CancelActivitySeriesCommand;
use App\Activities\Application\UseCase\CancelActivitySeries\CancelActivitySeriesHandler;
use App\Activities\Application\UseCase\CreateActivitySeries\CreateActivitySeriesCommand;
use App\Activities\Application\UseCase\CreateActivitySeries\CreateActivitySeriesHandler;
use App\Activities\Application\UseCase\GetActivitySeries\GetActivitySeriesHandler;
use App\Activities\Application\UseCase\GetActivitySeries\GetActivitySeriesQuery;
use App\Activities\Application\UseCase\ListActivitySeries\ListActivitySeriesHandler;
use App\Activities\Application\UseCase\ListActivitySeries\ListActivitySeriesQuery;
use App\Activities\Application\UseCase\PauseActivitySeries\PauseActivitySeriesCommand;
use App\Activities\Application\UseCase\PauseActivitySeries\PauseActivitySeriesHandler;
use App\Activities\Application\UseCase\ResumeActivitySeries\ResumeActivitySeriesCommand;
use App\Activities\Application\UseCase\ResumeActivitySeries\ResumeActivitySeriesHandler;
use App\Activities\Application\UseCase\UpdateActivitySeries\UpdateActivitySeriesCommand;
use App\Activities\Application\UseCase\UpdateActivitySeries\UpdateActivitySeriesHandler;
use App\Activities\Domain\Activity\ValueObject\ActivityGroupId;
use App\Activities\Domain\Activity\ValueObject\ActivityUserId;
use App\Activities\Domain\Series\Entity\ActivitySeries;
use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;
use App\Activities\Presentation\Http\Request\CancelActivitySeriesRequest;
use App\Activities\Presentation\Http\Request\CreateActivitySeriesRequest;
use App\Activities\Presentation\Http\Request\UpdateActivitySeriesRequest;
use App\Activities\Presentation\Http\Response\ActivitySeriesResponse;
use App\Shared\Application\Group\GroupAccessReaderInterface;
use App\Shared\Presentation\Http\OpenApi\ApiErrorExample;
use App\Shared\Presentation\Http\OpenApi\BadRequestResponse;
use App\Shared\Presentation\Http\OpenApi\ForbiddenResponse;
use App\Shared\Presentation\Http\OpenApi\InternalErrorResponse;
use App\Shared\Presentation\Http\OpenApi\ListSuccessResponse;
use App\Shared\Presentation\Http\OpenApi\NotFoundResponse;
use App\Shared\Presentation\Http\OpenApi\ResourceConflictResponse;
use App\Shared\Presentation\Http\OpenApi\SuccessResponse;
use App\Shared\Presentation\Http\OpenApi\TooManyRequestsResponse;
use App\Shared\Presentation\Http\OpenApi\UnauthorizedResponse;
use App\Shared\Presentation\Http\OpenApi\UnsupportedMediaTypeResponse;
use App\Shared\Presentation\Http\OpenApi\ValidationErrorResponse;
use App\Shared\Presentation\Http\RateLimit\RateLimitGuard;
use App\Shared\Presentation\Http\Response\ApiResponse;
use App\Shared\Presentation\Http\Response\ResultResponder;
use App\Shared\Presentation\Http\Validation\RequestViolationFactory;
use LogicException;
use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1')]
#[OA\Tag(name: 'Atividades')]
final class ActivitySeriesController extends AbstractController
{
    private const string UUID_REQUIREMENT = '[0-9a-fA-F-]{36}';

    public function __construct(
        private readonly CreateActivitySeriesHandler $createHandler,
        private readonly UpdateActivitySeriesHandler $updateHandler,
        private readonly GetActivitySeriesHandler $getHandler,
        private readonly ListActivitySeriesHandler $listHandler,
        private readonly PauseActivitySeriesHandler $pauseHandler,
        private readonly ResumeActivitySeriesHandler $resumeHandler,
        private readonly CancelActivitySeriesHandler $cancelHandler,
        private readonly ResultResponder $resultResponder,
        private readonly RateLimitGuard $rateLimitGuard,
        private readonly GroupAccessReaderInterface $groupAccessReader,
        private readonly ActivityAccessPolicy $accessPolicy,
        #[Autowire(service: 'limiter.activity_create')]
        private readonly RateLimiterFactoryInterface $createLimiter,
        #[Autowire(service: 'limiter.activity_manage')]
        private readonly RateLimiterFactoryInterface $manageLimiter,
    ) {
    }

    /**
     * Criar série de atividades
     *
     * Cria uma série recorrente e materializa as primeiras ocorrências. Apenas
     * administradores do grupo e administradores SIGAME podem criar.
     */
    #[Route('/groups/{groupId}/activity-series', name: 'app_activity_series_create', methods: ['POST'], requirements: ['groupId' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[SuccessResponse(dataModel: ActivitySeriesResponse::class, response: Response::HTTP_CREATED, description: 'Série criada.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[ResourceConflictResponse(examples: [
        'ACTIVITY_GROUP_NOT_ACTIVE' => new ApiErrorExample(
            message: 'O grupo precisa ter ao menos 3 membros aprovados para receber atividades.',
            field: 'groupId',
            summary: 'Grupo em formação',
            description: 'O grupo ainda não atingiu o mínimo de membros aprovados.',
        ),
    ], fields: ['groupId' => 'Grupo da série.'])]
    #[ValidationErrorResponse(
        examples: [
            'FIELD_REQUIRED' => new ApiErrorExample(
                message: 'O título é obrigatório.',
                field: 'title',
                summary: 'Erros de validação',
                description: 'Um ou mais campos da série estão ausentes ou inválidos.',
            ),
        ],
        fields: [
            'title' => 'Título da atividade.',
            'startsAt' => 'Primeira ocorrência em ISO 8601.',
            'estimatedDurationMinutes' => 'Duração média em minutos.',
            'meetingPoint' => 'Ponto de encontro.',
            'route' => 'Ponto final ou trajeto.',
            'estimatedDistanceMeters' => 'Distância estimada em metros.',
            'recurrence.frequency' => 'Frequência da série.',
            'recurrence.interval' => 'Intervalo em dias ou semanas.',
            'recurrence.byWeekday' => 'Dias da semana.',
            'recurrence.startTime' => 'Horário local.',
            'recurrence.endsOn' => 'Data final.',
            'recurrence.maxOccurrences' => 'Número máximo de encontros.',
            'recurrence.timezone' => 'Fuso horário.',
        ],
    )]
    #[TooManyRequestsResponse]
    #[BadRequestResponse]
    #[UnsupportedMediaTypeResponse]
    #[InternalErrorResponse]
    public function create(
        string $groupId,
        #[MapRequestPayload] CreateActivitySeriesRequest $request,
    ): JsonResponse {
        $actor = $this->actorId();
        $this->rateLimitGuard->assertWithin($this->createLimiter, $actor->value());

        if (null === $request->recurrence) {
            throw RequestViolationFactory::unprocessable(
                'FIELD_REQUIRED',
                'recurrence',
                'Informe a regra de recorrência.',
            );
        }

        $result = ($this->createHandler)(new CreateActivitySeriesCommand(
            groupId: ActivityGroupId::fromString($groupId),
            actorId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
            title: $request->title,
            description: $request->description,
            startsAt: $request->startsAt,
            estimatedDurationMinutes: $request->estimatedDurationMinutes,
            meetingPoint: $request->meetingPoint,
            route: $request->route,
            estimatedDistanceMeters: $request->estimatedDistanceMeters,
            recurrence: $request->recurrence->toInput(),
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeriesWithOccurrences $value */
        $value = $result->value();

        return $this->respondWithSeries($value->series, $actor, Response::HTTP_CREATED);
    }

    /**
     * Listar séries de atividades
     *
     * Lista as séries do grupo com as próximas ocorrências materializadas.
     */
    #[Route('/groups/{groupId}/activity-series', name: 'app_activity_series_list', methods: ['GET'], requirements: ['groupId' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[ListSuccessResponse(itemModel: ActivitySeriesResponse::class, description: 'Séries de atividades do grupo.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[TooManyRequestsResponse]
    #[InternalErrorResponse]
    public function list(string $groupId): JsonResponse
    {
        $actor = $this->actorId();

        $result = ($this->listHandler)(new ListActivitySeriesQuery(
            groupId: ActivityGroupId::fromString($groupId),
            viewerId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        $canManage = $this->canManage($groupId, $actor);

        /** @var list<ActivitySeriesWithOccurrences> $series */
        $series = $result->value();

        return ApiResponse::ok(array_map(
            static fn (ActivitySeriesWithOccurrences $item): ActivitySeriesResponse => ActivitySeriesResponse::fromEntity(
                $item->series,
                $item->occurrences,
                $actor,
                $canManage,
            ),
            $series,
        ))->toJsonResponse();
    }

    /**
     * Obter série de atividades
     *
     * Retorna a série com as próximas ocorrências materializadas.
     */
    #[Route('/groups/{groupId}/activity-series/{id}', name: 'app_activity_series_show', methods: ['GET'], requirements: ['groupId' => self::UUID_REQUIREMENT, 'id' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[SuccessResponse(dataModel: ActivitySeriesResponse::class, description: 'Dados da série.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[InternalErrorResponse]
    public function show(string $groupId, string $id): JsonResponse
    {
        $actor = $this->actorId();

        $result = ($this->getHandler)(new GetActivitySeriesQuery(
            groupId: ActivityGroupId::fromString($groupId),
            seriesId: ActivitySeriesId::fromString($id),
            viewerId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeriesWithOccurrences $value */
        $value = $result->value();

        return ApiResponse::ok($this->toResponse($value, $actor))->toJsonResponse();
    }

    /**
     * Atualizar série de atividades
     *
     * Atualiza o template e/ou a regra da série. Com `effectiveFrom`, encerra a
     * série atual e cria outra a partir da ocorrência informada.
     */
    #[Route('/groups/{groupId}/activity-series/{id}', name: 'app_activity_series_update', methods: ['PATCH'], requirements: ['groupId' => self::UUID_REQUIREMENT, 'id' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[SuccessResponse(dataModel: ActivitySeriesResponse::class, description: 'Série atualizada.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[ResourceConflictResponse(examples: [
        'ACTIVITY_SERIES_NOT_ACTIVE' => new ApiErrorExample(
            message: 'A série de atividades não está ativa e não pode ser alterada.',
            summary: 'Série encerrada',
            description: 'A série foi encerrada e não aceita mais alterações.',
        ),
    ])]
    #[ValidationErrorResponse(
        examples: [
            'FIELD_REQUIRED' => new ApiErrorExample(
                message: 'Informe ao menos um campo para atualização.',
                field: 'body',
                summary: 'Corpo vazio',
                description: 'O corpo está vazio ou um campo tem formato inválido.',
            ),
        ],
        fields: [
            'body' => 'Corpo da requisição.',
            'title' => 'Título da atividade.',
            'description' => 'Descrição.',
            'meetingPoint' => 'Ponto de encontro.',
            'route' => 'Ponto final ou trajeto.',
            'estimatedDistanceMeters' => 'Distância estimada.',
            'estimatedDurationMinutes' => 'Duração média.',
            'effectiveFrom' => 'Primeira ocorrência afetada.',
            'recurrence.frequency' => 'Frequência da série.',
            'recurrence.interval' => 'Intervalo em dias ou semanas.',
            'recurrence.byWeekday' => 'Dias da semana.',
            'recurrence.startTime' => 'Horário local.',
            'recurrence.endsOn' => 'Data final.',
            'recurrence.maxOccurrences' => 'Número máximo de encontros.',
            'recurrence.timezone' => 'Fuso horário.',
        ],
    )]
    #[TooManyRequestsResponse]
    #[BadRequestResponse]
    #[UnsupportedMediaTypeResponse]
    #[InternalErrorResponse]
    public function update(
        string $groupId,
        string $id,
        #[MapRequestPayload(mapWhenEmpty: true)] UpdateActivitySeriesRequest $request,
        HttpRequest $httpRequest,
    ): JsonResponse {
        $payload = $httpRequest->getPayload();

        $has = static fn (string $field): bool => $payload->has($field);

        $recurrence = $has('recurrence') && null !== $request->recurrence
            ? $request->recurrence->toInput()
            : null;

        if (!$has('title') && !$has('description') && !$has('meetingPoint') && !$has('route')
            && !$has('estimatedDistanceMeters') && !$has('estimatedDurationMinutes')
            && null === $recurrence && !$has('effectiveFrom')
        ) {
            throw RequestViolationFactory::unprocessable(
                'FIELD_REQUIRED',
                'body',
                'Informe ao menos um campo para atualização.',
            );
        }

        $actor = $this->actorId();
        $this->rateLimitGuard->assertWithin($this->manageLimiter, $actor->value());

        $result = ($this->updateHandler)(new UpdateActivitySeriesCommand(
            groupId: ActivityGroupId::fromString($groupId),
            seriesId: ActivitySeriesId::fromString($id),
            actorId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
            titleProvided: $has('title'),
            title: $request->title ?? '',
            descriptionProvided: $has('description'),
            description: $request->description,
            meetingPointProvided: $has('meetingPoint'),
            meetingPoint: $request->meetingPoint ?? '',
            routeProvided: $has('route'),
            route: $request->route ?? '',
            distanceProvided: $has('estimatedDistanceMeters'),
            estimatedDistanceMeters: $request->estimatedDistanceMeters ?? 0,
            durationProvided: $has('estimatedDurationMinutes'),
            estimatedDurationMinutes: $request->estimatedDurationMinutes,
            recurrence: $recurrence,
            effectiveFromProvided: $has('effectiveFrom'),
            effectiveFrom: $request->effectiveFrom ?? '',
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeriesWithOccurrences $value */
        $value = $result->value();

        return $this->respondWithSeries($value->series, $actor);
    }

    /**
     * Suspender série de atividades
     *
     * Pausa a geração de novas ocorrências, mantendo as já criadas.
     */
    #[Route('/groups/{groupId}/activity-series/{id}/pause', name: 'app_activity_series_pause', methods: ['POST'], requirements: ['groupId' => self::UUID_REQUIREMENT, 'id' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[SuccessResponse(dataModel: ActivitySeriesResponse::class, description: 'Série suspensa.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[ResourceConflictResponse(examples: [
        'ACTIVITY_SERIES_NOT_ACTIVE' => new ApiErrorExample(
            message: 'A série de atividades não está ativa e não pode ser alterada.',
            summary: 'Série encerrada',
            description: 'A série foi encerrada e não pode ser suspensa.',
        ),
    ])]
    #[TooManyRequestsResponse]
    #[InternalErrorResponse]
    public function pause(string $groupId, string $id): JsonResponse
    {
        $actor = $this->actorId();
        $this->rateLimitGuard->assertWithin($this->manageLimiter, $actor->value());

        $result = ($this->pauseHandler)(new PauseActivitySeriesCommand(
            groupId: ActivityGroupId::fromString($groupId),
            seriesId: ActivitySeriesId::fromString($id),
            actorId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeries $series */
        $series = $result->value();

        return $this->respondWithSeries($series, $actor);
    }

    /**
     * Reativar série de atividades
     *
     * Retoma uma série suspensa e repõe as ocorrências do horizonte.
     */
    #[Route('/groups/{groupId}/activity-series/{id}/resume', name: 'app_activity_series_resume', methods: ['POST'], requirements: ['groupId' => self::UUID_REQUIREMENT, 'id' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[SuccessResponse(dataModel: ActivitySeriesResponse::class, description: 'Série reativada.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[ResourceConflictResponse(examples: [
        'ACTIVITY_SERIES_NOT_ACTIVE' => new ApiErrorExample(
            message: 'A série de atividades não está ativa e não pode ser alterada.',
            summary: 'Série encerrada',
            description: 'A série foi encerrada e não pode ser reativada.',
        ),
    ])]
    #[TooManyRequestsResponse]
    #[InternalErrorResponse]
    public function resume(string $groupId, string $id): JsonResponse
    {
        $actor = $this->actorId();
        $this->rateLimitGuard->assertWithin($this->manageLimiter, $actor->value());

        $result = ($this->resumeHandler)(new ResumeActivitySeriesCommand(
            groupId: ActivityGroupId::fromString($groupId),
            seriesId: ActivitySeriesId::fromString($id),
            actorId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeriesWithOccurrences $value */
        $value = $result->value();

        return $this->respondWithSeries($value->series, $actor);
    }

    /**
     * Cancelar série de atividades
     *
     * Encerra a série e cancela as ocorrências futuras ainda agendadas.
     */
    #[Route('/groups/{groupId}/activity-series/{id}/cancel', name: 'app_activity_series_cancel', methods: ['POST'], requirements: ['groupId' => self::UUID_REQUIREMENT, 'id' => self::UUID_REQUIREMENT])]
    #[IsGranted('ROLE_USER')]
    #[Security(name: 'bearerAuth')]
    #[SuccessResponse(dataModel: ActivitySeriesResponse::class, description: 'Série encerrada.')]
    #[UnauthorizedResponse]
    #[ForbiddenResponse]
    #[NotFoundResponse]
    #[ResourceConflictResponse(examples: [
        'ACTIVITY_SERIES_NOT_ACTIVE' => new ApiErrorExample(
            message: 'A série de atividades não está ativa e não pode ser alterada.',
            summary: 'Série encerrada',
            description: 'A série já foi encerrada; a operação é idempotente.',
        ),
    ])]
    #[ValidationErrorResponse(
        examples: [
            'STRING_TOO_LONG' => new ApiErrorExample(
                message: 'O motivo do encerramento deve ter no máximo 500 caracteres.',
                field: 'reason',
                summary: 'Motivo inválido',
                description: 'O motivo informado excede o tamanho permitido.',
            ),
        ],
        fields: ['reason' => 'Motivo do encerramento.'],
    )]
    #[TooManyRequestsResponse]
    #[BadRequestResponse]
    #[UnsupportedMediaTypeResponse]
    #[InternalErrorResponse]
    public function cancel(
        string $groupId,
        string $id,
        #[MapRequestPayload(mapWhenEmpty: true)] CancelActivitySeriesRequest $request,
    ): JsonResponse {
        $actor = $this->actorId();
        $this->rateLimitGuard->assertWithin($this->manageLimiter, $actor->value());

        $result = ($this->cancelHandler)(new CancelActivitySeriesCommand(
            groupId: ActivityGroupId::fromString($groupId),
            seriesId: ActivitySeriesId::fromString($id),
            actorId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
            reason: $request->reason,
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeries $series */
        $series = $result->value();

        return $this->respondWithSeries($series, $actor);
    }

    private function respondWithSeries(
        ActivitySeries $series,
        ActivityUserId $actor,
        int $status = Response::HTTP_OK,
    ): JsonResponse {
        $result = ($this->getHandler)(new GetActivitySeriesQuery(
            groupId: $series->groupId(),
            seriesId: $series->id(),
            viewerId: $actor,
            isAdminSigame: $this->isGranted('ROLE_ADMIN_SIGAME'),
        ));

        if ($result->isFailure()) {
            return $this->resultResponder->failure($result);
        }

        /** @var ActivitySeriesWithOccurrences $value */
        $value = $result->value();

        return ApiResponse::ok($this->toResponse($value, $actor))->toJsonResponse($status);
    }

    private function toResponse(ActivitySeriesWithOccurrences $value, ActivityUserId $actor): ActivitySeriesResponse
    {
        return ActivitySeriesResponse::fromEntity(
            $value->series,
            $value->occurrences,
            $actor,
            $this->canManage($value->series->groupId()->value(), $actor),
        );
    }

    private function canManage(string $groupId, ActivityUserId $actor): bool
    {
        $group = $this->groupAccessReader->snapshot($groupId, $actor->value());

        return null === $this->accessPolicy->canManage($group, $this->isGranted('ROLE_ADMIN_SIGAME'));
    }

    private function actorId(): ActivityUserId
    {
        $user = $this->getUser();

        if (null === $user) {
            throw new LogicException('Usuário autenticado ausente.');
        }

        return ActivityUserId::fromString($user->getUserIdentifier());
    }
}
