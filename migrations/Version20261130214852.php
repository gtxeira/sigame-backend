<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130214852 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cria activity_series e vincula ocorrências em activities.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE activity_series (id UUID NOT NULL, group_id UUID NOT NULL, created_by UUID NOT NULL, title VARCHAR(100) NOT NULL, description VARCHAR(500) DEFAULT NULL, meeting_point VARCHAR(255) NOT NULL, route VARCHAR(500) NOT NULL, estimated_distance_meters INT NOT NULL, estimated_duration_minutes INT DEFAULT NULL, frequency VARCHAR(20) NOT NULL, interval SMALLINT NOT NULL, by_weekday JSON NOT NULL, starts_on DATE NOT NULL, start_time VARCHAR(5) NOT NULL, timezone VARCHAR(64) NOT NULL, ends_on DATE DEFAULT NULL, max_occurrences SMALLINT DEFAULT NULL, status VARCHAR(20) NOT NULL, paused_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL, ended_at TIMESTAMP(6) WITH TIME ZONE DEFAULT NULL, ended_by UUID DEFAULT NULL, end_reason VARCHAR(500) DEFAULT NULL, created_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(6) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_activity_series_group_status ON activity_series (group_id, status)');
        $this->addSql('CREATE INDEX idx_activity_series_status_created ON activity_series (status, created_at)');
        $this->addSql('ALTER TABLE activities ADD series_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE activities ADD occurrence_date DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE activities ADD series_customized BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_activities_series_occurrence ON activities (series_id, occurrence_date)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_activities_series_occurrence');
        $this->addSql('ALTER TABLE activities DROP series_id');
        $this->addSql('ALTER TABLE activities DROP occurrence_date');
        $this->addSql('ALTER TABLE activities DROP series_customized');
        $this->addSql('DROP TABLE activity_series');
    }
}
