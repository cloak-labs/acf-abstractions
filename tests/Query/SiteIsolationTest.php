<?php

declare(strict_types=1);

namespace {
  if (!function_exists('get_current_blog_id')) {
    function get_current_blog_id(): int { return $GLOBALS['querySite'] ?? 1; }
  }
  if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int { return $GLOBALS['queryViewer'] ?? 1; }
  }
}

namespace CloakWP\ACF\Tests\Query {
  use CloakWP\ACF\Query\MemoizedQueryExecutor;
  use CloakWP\ACF\Query\QueryExecutor;
  use PHPUnit\Framework\TestCase;

  final class SiteIsolationTest extends TestCase
  {
    public function testOverlappingQueriesStayScopedToTheSiteAndViewer(): void
    {
      $inner = new class implements QueryExecutor {
        public int $calls = 0;
        public function getPosts(array $args): array
        {
          return [(object) ['ID' => ++$this->calls]];
        }
      };
      $executor = new MemoizedQueryExecutor($inner);
      try {
        foreach ([[1, 1, 1], [2, 1, 2], [2, 2, 3], [1, 1, 1]] as [$site, $user, $expected]) {
          $GLOBALS['querySite'] = $site;
          $GLOBALS['queryViewer'] = $user;
          self::assertSame($expected, $executor->getPosts(['post_type' => 'page'])[0]->ID);
        }
      } finally {
        unset($GLOBALS['querySite'], $GLOBALS['queryViewer']);
      }
    }
  }
}
