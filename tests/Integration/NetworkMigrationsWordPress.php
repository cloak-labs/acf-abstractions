<?php

declare(strict_types=1);

use CloakWP\ACF\Database\Migrations\Migration;
use CloakWP\ACF\Database\Migrations\Migrator;
use CloakWP\ACF\Database\Migrations\Storage\PostMetaStorage;

if (getenv('CLOAKWP_TEST_SITE') !== 'disposable' || home_url() !== 'http://example.test' || !is_multisite()) {
  throw new RuntimeException('Run only on a disposable WordPress network.');
}
$original = get_current_blog_id();
$sites = get_sites(['fields' => 'ids', 'number' => 0]);
if (count($sites) !== 3) {
  throw new RuntimeException('The fixture needs three sites.');
}
$name = wp_unique_id('network_heading_') . '_' . time();
foreach ($sites as $site) {
  switch_to_blog((int) $site);
  try {
    $post = wp_insert_post(['post_title' => 'Example', 'post_status' => 'publish']);
    add_post_meta($post, $name, "Value $site");
    add_post_meta($post, "_$name", 'field_source');
  } finally {
    restore_current_blog();
  }
}
$fail = true;
$calls = [];
$migration = Migration::make($name)->description('Network resume test')
  ->before([['key' => 'field_source', 'name' => $name, 'type' => 'text']])
  ->after([['key' => 'field_dest', 'name' => $name, 'type' => 'text']])
  ->transformFieldValue($name, static function ($value) use (&$calls, &$fail, $sites) {
    $id = get_current_blog_id();
    $calls[] = $id;
    if ($fail && $id === (int) $sites[1]) {
      throw new RuntimeException('Simulated interruption');
    }
    return strtoupper($value);
  })
  ->forStorageLocation(new PostMetaStorage());
$runner = (new Migrator())->setMultisite(true);
$first = $runner->run($migration);
if ($first->isSuccess() || get_current_blog_id() !== $original || count($calls) !== 3) {
  throw new RuntimeException('Unexpected first attempt. ' . $first->getMessage());
}
$fail = false;
$calls = [];
$second = $runner->run($migration);
if (!$second->isSuccess() || $calls !== [(int) $sites[1]] || get_current_blog_id() !== $original) {
  throw new RuntimeException('Retry should visit only the interrupted site. ' . $second->getMessage());
}
echo "Network interruption, site restoration and resume passed.\n";
