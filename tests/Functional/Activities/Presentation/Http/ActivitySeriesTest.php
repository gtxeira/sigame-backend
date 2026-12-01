<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Response;

it('creates a weekly series and materializes occurrences', function () {
    $context = activityTestGroupWithMembers($this, 'series-create');

    $response = $this->api->post(
        'app_activity_series_create',
        activitySeriesTestPayload(),
        ['groupId' => $context['groupId']],
        groupTestServer($context['adminToken']),
    );

    expect($response->getStatusCode())->toBe(Response::HTTP_CREATED);

    $data = authTestBody($response)['data'];

    expect($data['status'])->toBe('active')
        ->and($data['recurrence']['frequency'])->toBe('weekly')
        ->and($data['recurrence']['description'])->toContain('às 19:00')
        ->and($data['nextOccurrences'])->not->toBeEmpty()
        ->and($data['nextOccurrences'][0]['seriesId'])->toBe($data['id'])
        ->and($data['nextOccurrences'][0]['occurrenceDate'])->not->toBeNull();
});

it('lets members list series and blocks non-members', function () {
    $context = activityTestGroupWithMembers($this, 'series-list');
    $series = activitySeriesTestCreate($this, $context['adminToken'], $context['groupId']);

    $memberToken = $context['members'][array_key_first($context['members'])];
    $list = $this->api->get(
        'app_activity_series_list',
        [],
        ['groupId' => $context['groupId']],
        groupTestServer($memberToken),
    );

    expect($list->getStatusCode())->toBe(Response::HTTP_OK)
        ->and(authTestBody($list)['data'])->toHaveCount(1)
        ->and(authTestBody($list)['data'][0]['id'])->toBe($series['id']);

    $outsider = groupTestCreateUser($this, 'series-outsider@example.com');
    $outsiderToken = groupTestAccessToken($this, 'series-outsider@example.com');

    $forbidden = $this->api->get(
        'app_activity_series_list',
        [],
        ['groupId' => $context['groupId']],
        groupTestServer($outsiderToken),
    );

    expect($forbidden->getStatusCode())->toBe(Response::HTTP_FORBIDDEN)
        ->and($outsider->id()->value())->not->toBeEmpty();
});

it('pauses, resumes and cancels a series', function () {
    $context = activityTestGroupWithMembers($this, 'series-lifecycle');
    $series = activitySeriesTestCreate($this, $context['adminToken'], $context['groupId']);
    $params = ['groupId' => $context['groupId'], 'id' => $series['id']];
    $server = groupTestServer($context['adminToken']);

    $pause = $this->api->post('app_activity_series_pause', [], $params, $server);
    expect($pause->getStatusCode())->toBe(Response::HTTP_OK)
        ->and(authTestBody($pause)['data']['status'])->toBe('paused');

    $resume = $this->api->post('app_activity_series_resume', [], $params, $server);
    expect($resume->getStatusCode())->toBe(Response::HTTP_OK)
        ->and(authTestBody($resume)['data']['status'])->toBe('active');

    $cancel = $this->api->post(
        'app_activity_series_cancel',
        ['reason' => 'Mudança de horário do grupo.'],
        $params,
        $server,
    );

    $cancelled = authTestBody($cancel)['data'];

    expect($cancel->getStatusCode())->toBe(Response::HTTP_OK)
        ->and($cancelled['status'])->toBe('ended')
        ->and($cancelled['endReason'])->toBe('Mudança de horário do grupo.')
        ->and($cancelled['nextOccurrences'])->toBe([]);
});

it('updates the template of future occurrences in place', function () {
    $context = activityTestGroupWithMembers($this, 'series-update');
    $series = activitySeriesTestCreate($this, $context['adminToken'], $context['groupId']);

    $response = $this->api->patch(
        'app_activity_series_update',
        ['title' => 'Corrida atualizada'],
        ['groupId' => $context['groupId'], 'id' => $series['id']],
        groupTestServer($context['adminToken']),
    );

    $data = authTestBody($response)['data'];

    expect($response->getStatusCode())->toBe(Response::HTTP_OK)
        ->and($data['id'])->toBe($series['id'])
        ->and($data['title'])->toBe('Corrida atualizada')
        ->and($data['nextOccurrences'][0]['title'])->toBe('Corrida atualizada');
});

it('regenerates occurrences when the series time changes', function () {
    $context = activityTestGroupWithMembers($this, 'series-time-change');
    $series = activitySeriesTestCreate($this, $context['adminToken'], $context['groupId']);

    $response = $this->api->patch(
        'app_activity_series_update',
        [
            'recurrence' => [
                'frequency' => $series['recurrence']['frequency'],
                'interval' => $series['recurrence']['interval'],
                'byWeekday' => $series['recurrence']['byWeekday'],
                'startTime' => '20:00',
            ],
        ],
        ['groupId' => $context['groupId'], 'id' => $series['id']],
        groupTestServer($context['adminToken']),
    );

    $data = authTestBody($response)['data'];

    expect($response->getStatusCode())->toBe(Response::HTTP_OK)
        ->and($data['recurrence']['startTime'])->toBe('20:00')
        ->and($data['recurrence']['description'])->toContain('20:00')
        ->and($data['nextOccurrences'])->not->toBeEmpty();
});

it('splits the series from a chosen occurrence', function () {
    $context = activityTestGroupWithMembers($this, 'series-split');
    $series = activitySeriesTestCreate($this, $context['adminToken'], $context['groupId']);
    $effective = $series['nextOccurrences'][1]['occurrenceDate'];

    $response = $this->api->patch(
        'app_activity_series_update',
        [
            'title' => 'Corrida depois do corte',
            'effectiveFrom' => $effective,
        ],
        ['groupId' => $context['groupId'], 'id' => $series['id']],
        groupTestServer($context['adminToken']),
    );

    $newSeries = authTestBody($response)['data'];

    expect($response->getStatusCode())->toBe(Response::HTTP_OK)
        ->and($newSeries['id'])->not->toBe($series['id'])
        ->and($newSeries['recurrence']['startsOn'])->toBe($effective)
        ->and($newSeries['title'])->toBe('Corrida depois do corte');

    $list = $this->api->get(
        'app_activity_series_list',
        [],
        ['groupId' => $context['groupId']],
        groupTestServer($context['adminToken']),
    );

    $statuses = array_column(authTestBody($list)['data'], 'status', 'id');

    expect($statuses[$series['id']])->toBe('ended')
        ->and($statuses[$newSeries['id']])->toBe('active');
});

it('rejects invalid recurrence rules and non-admin writers', function () {
    $context = activityTestGroupWithMembers($this, 'series-validation');

    $invalid = activitySeriesTestPayload();
    $invalid['recurrence'] = [
        'frequency' => 'daily',
        'interval' => 1,
        'byWeekday' => [2],
    ];

    $response = $this->api->post(
        'app_activity_series_create',
        $invalid,
        ['groupId' => $context['groupId']],
        groupTestServer($context['adminToken']),
    );

    expect($response->getStatusCode())->toBe(Response::HTTP_UNPROCESSABLE_ENTITY)
        ->and($this->api->errorCodes())->toContain('INVALID_CHOICE');

    $memberToken = $context['members'][array_key_first($context['members'])];

    $forbidden = $this->api->post(
        'app_activity_series_create',
        activitySeriesTestPayload(),
        ['groupId' => $context['groupId']],
        groupTestServer($memberToken),
    );

    expect($forbidden->getStatusCode())->toBe(Response::HTTP_FORBIDDEN);
});
