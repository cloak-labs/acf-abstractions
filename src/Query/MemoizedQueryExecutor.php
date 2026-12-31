<?php

declare(strict_types=1);

namespace CloakWP\ACF\Query;

final class MemoizedQueryExecutor implements QueryExecutor
{
  /** @var array<string, list<object>> */
  private array $cache = [];

  public function __construct(private QueryExecutor $inner)
  {
  }

  public function getPosts(array $args): array
  {
    $site = function_exists('get_current_blog_id') ? get_current_blog_id() : 1;
    $viewer = function_exists('get_current_user_id') ? get_current_user_id() : 0;
    $key = serialize([$site, $viewer, $this->normalize($args)]);

    return $this->cache[$key] ??= $this->inner->getPosts($args);
  }

  public function reset(): void
  {
    $this->cache = [];
  }

  /**
   * @param array<string, mixed> $args
   * @return array<string, mixed>
   */
  private function normalize(array $args): array
  {
    ksort($args);

    if (isset($args['post_type']) && is_array($args['post_type'])) {
      $types = $args['post_type'];
      sort($types);
      $args['post_type'] = array_values($types);
    }

    return $args;
  }
}
