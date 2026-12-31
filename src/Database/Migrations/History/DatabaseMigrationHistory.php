<?php

declare(strict_types=1);

namespace CloakWP\ACF\Database\Migrations\History;

use CloakWP\ACF\Database\Migrations\MigrationInterface;

/**
 * Tracks migration history in the database
 */
class DatabaseMigrationHistory implements MigrationHistoryInterface
{
  public function __construct(private readonly ?string $tableName = null)
  {
    if ($tableName !== null && !preg_match('/^[a-zA-Z0-9_]+$/D', $tableName)) {
      throw new \InvalidArgumentException('Invalid migration history table.');
    }
  }

  private function table(): string
  {
    global $wpdb;
    // Resolve after switch_to_blog, including when the same migrator is reused.
    return $this->tableName ?? $wpdb->prefix . 'acf_migrations';
  }

  private function exists(): bool
  {
    global $wpdb;
    $table = $this->table();
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($wpdb->last_error !== '') {
      throw new \RuntimeException("Cannot inspect migration history for $table.");
    }
    if ($found === null && $this->tableName === null && $table !== 'acf_migrations') {
      // The legacy table has no site ID. Never infer ownership or replay history.
      $legacy = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like('acf_migrations')));
      if ($legacy !== null || $wpdb->last_error !== '') {
        throw new \RuntimeException("Review the legacy acf_migrations table and assign its rows to $table before continuing.");
      }
    }
    return $found === $table;
  }

  /** DDL must run before the data transaction. Planning never calls this. */
  public function prepareForWrite(): void
  {
    global $wpdb;
    if (!$this->exists()) {
      $charset_collate = $wpdb->get_charset_collate();

      $sql = "CREATE TABLE {$this->table()} (
          id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
          name varchar(255) NOT NULL,
          description text,
          batch int(11) NOT NULL,
          run_at datetime DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY  (id),
          UNIQUE KEY name (name)
      ) $charset_collate;";

      require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
      dbDelta($sql);
      if (!$this->exists()) {
        throw new \RuntimeException('Could not create the migration history table.');
      }
    }
  }

  /**
   * Get the next batch number
   */
  private function getNextBatchNumber(): int
  {
    global $wpdb;

    $batch = $wpdb->get_var("SELECT MAX(batch) FROM {$this->table()}");
    return (int) $batch + 1;
  }

  /**
   * Check if a migration has been run
   */
  public function hasRun(string $migrationName): bool
  {
    global $wpdb;
    if (!$this->exists()) {
      return false;
    }

    $count = $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM {$this->table()} WHERE name = %s",
        $migrationName
      )
    );

    if ($wpdb->last_error !== '') {
      throw new \RuntimeException('Cannot read migration history.');
    }
    return (int) $count > 0;
  }

  /**
   * Add a migration to history
   */
  public function add(MigrationInterface $migration): bool
  {
    global $wpdb;

    $this->prepareForWrite();
    $batch = $this->getNextBatchNumber();

    $result = $wpdb->insert(
      $this->table(),
      [
        'name' => $migration->getName(),
        'description' => $migration->getDescription(),
        'batch' => $batch
      ]
    );

    return $result === 1;
  }

  /**
   * Remove a migration from history
   */
  public function remove(string $migrationName): bool
  {
    global $wpdb;

    $result = $wpdb->delete(
      $this->table(),
      ['name' => $migrationName]
    );

    return $result === 1;
  }

  /**
   * Get all migrations that have been run
   */
  public function getAll(): array
  {
    global $wpdb;
    if (!$this->exists()) {
      return [];
    }

    $migrations = $wpdb->get_results(
      "SELECT * FROM {$this->table()} ORDER BY id ASC",
      ARRAY_A
    );

    return $migrations ?: [];
  }

  /**
   * Get the most recent migrations
   */
  public function getRecent(int $limit = 10): array
  {
    global $wpdb;
    if (!$this->exists()) {
      return [];
    }

    $migrations = $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM {$this->table()} ORDER BY id DESC LIMIT %d",
        $limit
      ),
      ARRAY_A
    );

    return $migrations ?: [];
  }

  /**
   * Get migrations from a specific batch
   */
  public function getBatch(int $batch): array
  {
    global $wpdb;
    if (!$this->exists()) {
      return [];
    }

    $migrations = $wpdb->get_results(
      $wpdb->prepare(
        "SELECT * FROM {$this->table()} WHERE batch = %d ORDER BY id ASC",
        $batch
      ),
      ARRAY_A
    );

    return $migrations ?: [];
  }

  /**
   * Get the last batch number
   */
  public function getLastBatchNumber(): int
  {
    global $wpdb;
    if (!$this->exists()) {
      return 0;
    }

    $batch = $wpdb->get_var("SELECT MAX(batch) FROM {$this->table()}");
    return (int) $batch;
  }

  /**
   * Remove all migrations from a specific batch
   */
  public function removeBatch(int $batch): bool
  {
    global $wpdb;

    $result = $wpdb->delete(
      $this->table(),
      ['batch' => $batch]
    );

    return $result !== false;
  }
}