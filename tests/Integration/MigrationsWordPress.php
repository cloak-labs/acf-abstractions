<?php

declare(strict_types=1);

use CloakWP\ACF\Database\Migrations\History\DatabaseMigrationHistory;
use CloakWP\ACF\Database\Migrations\Migration;
use CloakWP\ACF\Database\Migrations\Migrator;
use CloakWP\ACF\Database\Migrations\Storage\PostMetaStorage;

if (getenv('CLOAKWP_TEST_SITE') !== 'disposable' || home_url() !== 'http://example.test') {
  throw new RuntimeException('Run only against an empty, disposable WordPress site.');
}
global $wpdb;
$check = static function ($ok, $message) {
  if (!$ok) {
    throw new RuntimeException($message);
  }
};
$ids = [];
foreach (['First', 'Second', 'Unrelated'] as $value) {
  $id = wp_insert_post(['post_type' => 'page', 'post_title' => $value, 'post_status' => 'publish']);
  add_post_meta($id, 'headline', $value);
  add_post_meta($id, '_headline', $value === 'Unrelated' ? 'field_other' : 'field_original');
  $ids[] = $id;
}
$work = Migration::make('rename_headline')->description('Rename the heading')
  ->before([['key' => 'field_original', 'name' => 'headline', 'type' => 'text']])
  ->after([['key' => 'field_new', 'name' => 'heading', 'type' => 'text']])
  ->nameChanges(['headline' => 'heading'])
  ->transformFieldValue('headline', 'strtoupper')
  ->forStorageLocation(new PostMetaStorage());
$table = $wpdb->prefix . 'acf_migrations';
$exists = static fn() => $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
$read = static fn($id, $key) => $wpdb->get_var($wpdb->prepare(
  "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $id, $key
));
$migrator = new Migrator();
$plan = $migrator->dryRun($work);
$check($plan->isSuccess(), $plan->getMessage());
$check(!$exists() && $read($ids[0], 'headline') === 'First', 'Dry run wrote changes.');
$failing = new class extends DatabaseMigrationHistory {
  public function add(\CloakWP\ACF\Database\Migrations\MigrationInterface $migration): bool { return false; }
};
$result = (new Migrator(migrationHistory: $failing))->run($work);
$check(!$result->isSuccess() && $read($ids[1], 'headline') === 'Second', 'History failure did not roll back.');
$check(get_post_meta($ids[0], 'headline', true) === 'First', 'Fixture read failed.');
$result = $migrator->run($work);
$check($result->isSuccess(), $result->getMessage());
$check($read($ids[0], 'heading') === 'FIRST' && $read($ids[1], 'heading') === 'SECOND', 'Values were merged.');
$check($read($ids[0], '_heading') === 'field_new' && $read($ids[2], 'headline') === 'Unrelated', 'Reference mismatch.');
$check(!$migrator->run($work)->isSuccess(), 'The same migration ran twice.');
$check(get_post_meta($ids[0], 'heading', true) === 'FIRST', 'WordPress metadata cache retained the old field.');
$check(get_post_meta($ids[0], 'headline', true) === '', 'The old field remained visible.');
echo "Migration dry run, rollback, independent values and restart passed.\n";
