<?php

declare(strict_types=1);

use App\Activities\Domain\Series\ValueObject\ActivitySeriesId;
use App\Activities\Infrastructure\Persistence\ORM\Type\ActivitySeriesIdType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

it('declares the activity series id as uuid', function () {
    expect((new ActivitySeriesIdType())->getSQLDeclaration([], new PostgreSQLPlatform()))->toBe('UUID');
});

it('converts the activity series id to and from the database', function () {
    $type = new ActivitySeriesIdType();
    $id = ActivitySeriesId::generate();

    expect($type->convertToDatabaseValue($id, new PostgreSQLPlatform()))->toBe($id->value())
        ->and($type->convertToPHPValue($id->value(), new PostgreSQLPlatform()))->toBeInstanceOf(ActivitySeriesId::class);
});
