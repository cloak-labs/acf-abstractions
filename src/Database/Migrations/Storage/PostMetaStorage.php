<?php

declare(strict_types=1);

namespace CloakWP\ACF\Database\Migrations\Storage;

/**
 * Storage location for ACF fields stored in Post Meta
 */
class PostMetaStorage extends AbstractStorageLocation
{
  /** @var array<int, true> */
  private array $changedObjects = [];

  public function invalidateCaches(): void
  {
    $group = $this->getStorageType();
    foreach ($this->changedObjects as $id => $_) {
      wp_cache_delete($id, $group);
    }
    $this->changedObjects = [];
  }

  /**
   * The primary key column name
   * 
   * @var string
   */
  protected string $primaryKeyColumn = 'meta_id';

  /**
   * The parent ID column name (post_id, term_id, user_id, etc.)
   * 
   * @var string
   */
  protected string $parentIdColumn = 'post_id';

  /**
   * The meta key column name
   * 
   * @var string
   */
  protected string $metaKeyColumn = 'meta_key';

  /**
   * The meta value column name
   * 
   * @var string
   */
  protected string $metaValueColumn = 'meta_value';

  /**
   * Get the full table name with prefix
   */
  protected function getTable(): string
  {
    global $wpdb;
    return $wpdb->postmeta;
  }

  /**
   * Read a field value from post meta
   */
  public function read(string $fieldName, bool $isKeyRef = false, ?string $value = null): mixed
  {
    global $wpdb;

    $metaKey = $this->buildFieldName($fieldName, $isKeyRef);

    if ($value) {
      $query = $wpdb->prepare(
        "SELECT {$this->metaValueColumn} FROM {$this->getTable()} WHERE {$this->metaKeyColumn} = %s AND {$this->metaValueColumn} = %s LIMIT 1",
        $metaKey,
        $value
      );
    } else {
      $query = $wpdb->prepare(
        "SELECT {$this->metaValueColumn} FROM {$this->getTable()} WHERE {$this->metaKeyColumn} = %s LIMIT 1",
        $metaKey
      );
    }

    $result = $wpdb->get_var($query);
    return $result !== null ? maybe_unserialize($result) : false;
  }

  /**
   * Migrate each row with its own value. ACF reference rows distinguish fields
   * that share a name across different field groups.
   *
   * @return array{key:int,value:int}
   */
  public function migrateRows(
    string $oldName,
    string $newName,
    string $oldKey,
    string $newKey,
    ?callable $transform,
  ): array {
    global $wpdb;
    $table = $this->getTable();
    $old = $this->buildFieldName($oldName);
    $new = $this->buildFieldName($newName);
    $counts = ['key' => 0, 'value' => 0];
    $cursor = 0;
    $lock = $this->isDryRun() ? '' : ' FOR UPDATE';

    do {
      $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT {$this->primaryKeyColumn} AS row_id, {$this->parentIdColumn} AS owner_id,
                meta_key, meta_value FROM $table WHERE meta_key IN (%s, %s)
         AND {$this->primaryKeyColumn} > %d ORDER BY {$this->primaryKeyColumn} LIMIT 250$lock",
        $old, "_$old", $cursor
      ));
      if ($wpdb->last_error !== '' || !is_array($rows)) {
        throw new \RuntimeException("Cannot read metadata for $old.");
      }
      // Examine the entire batch before writing either half of an ACF pair.
      $updates = [];
      foreach ($rows as $row) {
        $cursor = (int) $row->row_id;
        $reference = $row->meta_key === "_$old";
        if ($reference && $row->meta_value !== $oldKey) {
          continue;
        }
        if (!$reference) {
          $keys = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_value FROM $table WHERE {$this->parentIdColumn} = %d AND meta_key IN (%s, %s)$lock",
            $row->owner_id, "_$old", "_$new"
          ));
          if ($wpdb->last_error !== '') {
            throw new \RuntimeException("Cannot resolve the field reference for $old.");
          }
          if ($keys && !in_array($oldKey, $keys, true) && !in_array($newKey, $keys, true)) {
            continue;
          }
        }
        $destination = $reference ? "_$new" : $new;
        if ($new !== $old) {
          $conflict = $wpdb->get_var($wpdb->prepare(
            "SELECT {$this->primaryKeyColumn} FROM $table WHERE {$this->parentIdColumn} = %d AND meta_key = %s LIMIT 1$lock",
            $row->owner_id, $destination
          ));
          if ($conflict !== null || $wpdb->last_error !== '') {
            throw new \RuntimeException("Cannot safely rename $old to $new for record {$row->owner_id}.");
          }
        }
        $value = $reference ? $newKey : $row->meta_value;
        if (!$reference && $transform !== null) {
          $value = maybe_serialize($transform(maybe_unserialize($value)));
        }
        if ($row->meta_key === $destination && $value === $row->meta_value) {
          continue;
        }
        ++$counts[$reference ? 'key' : 'value'];
        if (!$this->isDryRun()) {
          $this->changedObjects[(int) $row->owner_id] = true;
        }
        $updates[$cursor] = ['meta_key' => $destination, 'meta_value' => $value];
      }
      if (!$this->isDryRun()) {
        foreach ($updates as $id => $data) {
          if ($wpdb->update($table, $data, [$this->primaryKeyColumn => $id]) === false) {
            throw new \RuntimeException("Cannot migrate metadata row $id.");
          }
        }
      }
    } while (count($rows) === 250);

    return $counts;
  }

  /**
   * Update all occurrences of the given old field name with the new field name and value
   */
  public function update(string $oldFieldName, string $newFieldName, mixed $newFieldValue, bool $isKeyRef = false): int
  {
    $oldMetaKey = $this->buildFieldName($oldFieldName, $isKeyRef);

    if ($this->isDryRun()) {
      // For dry runs, estimate the number of rows that would be affected
      global $wpdb;

      // $column = $isKeyRef ? $this->metaValueColumn : $this->metaKeyColumn;

      return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$this->getTable()} WHERE {$this->metaKeyColumn} = %s",
        $oldMetaKey
      ));
    }

    global $wpdb;

    $newMetaKey = $this->buildFieldName($newFieldName, $isKeyRef);

    // Update existing records
    $numUpdated = $wpdb->update(
      $this->getTable(),
      [
        $this->metaKeyColumn => $newMetaKey,
        $this->metaValueColumn => maybe_serialize($newFieldValue),
      ],
      [$this->metaKeyColumn => $oldMetaKey],
      ['%s', '%s'],
      ['%s']
    );

    if ($numUpdated === false) {
      throw new \RuntimeException('Unable to update field metadata.');
    }
    return $numUpdated;
  }

  /**
   * Delete a field from post meta
   */
  public function delete(string $fieldName, bool $isKeyRef = false): int
  {
    if ($this->isDryRun()) {
      // For dry runs, estimate the number of rows that would be affected
      global $wpdb;
      $metaKey = $this->buildFieldName($fieldName, $isKeyRef);

      return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$this->getTable()} WHERE {$this->metaKeyColumn} = %s",
        $metaKey
      ));
    }

    global $wpdb;

    $metaKey = $this->buildFieldName($fieldName, $isKeyRef);

    $result = $wpdb->delete(
      $this->getTable(),
      [$this->metaKeyColumn => $metaKey],
      ['%s']
    );

    if ($result === false) {
      throw new \RuntimeException('Unable to delete field metadata.');
    }
    return $result;
  }

  /**
   * Find fields matching a pattern
   */
  public function findFields(string $pattern): array
  {
    global $wpdb;

    $query = $wpdb->prepare(
      "SELECT {$this->primaryKeyColumn}, {$this->parentIdColumn}, {$this->metaKeyColumn} 
       FROM {$this->getTable()} 
       WHERE {$this->metaKeyColumn} LIKE %s",
      $pattern
    );

    return $wpdb->get_results($query);
  }

  /**
   * Get the storage type name
   */
  public function getStorageType(): string
  {
    return 'post_meta';
  }
}