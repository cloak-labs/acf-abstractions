<?php

namespace CloakWP\ACF;

/**
 * A singleton that stores and makes accessible all `CloakWP\ACF\Block` instances throughout the project
 */
class BlockRegistry
{
  /** Stores the BlockRegistry Singleton instance. */
  private static $instance;

  /** @var array<int, array<string, Block>> Catalogs are isolated by multisite blog. */
  protected array $blocks = [];

  /** @var array<int, callable(): list<Block>> */
  private array $catalogs = [];

  /** Delay building the complete InnerBlocks menu until a field asks for it. */
  public function deferCatalog(callable $load): void
  {
    $this->catalogs[$this->siteId()] = $load;
  }

  private function __construct() {}

  /** Returns the BlockRegistry Singleton instance. */
  public static function getInstance(): static
  {
    if (self::$instance === null) {
      self::$instance = new self();
    }
    return self::$instance;
  }

  public function addBlock(Block $block): static
  {
    $name = $block->parsedBlockJson['name'] ?? $block->getFieldGroupSettings()['name'];
    $this->blocks[$this->siteId()][$name] = $block;

    return $this;
  }

  /**
   * Returns an array of all registered Block instances.
   * 
   * @return Block[] Array of Block instances.
   */
  public function getBlocks(): array
  {
    $site = $this->siteId();
    if (isset($this->catalogs[$site])) {
      $load = $this->catalogs[$site];
      unset($this->catalogs[$site]);
      $catalog = [];
      foreach ($load() as $block) {
        $catalog[$block->parsedBlockJson['name']] = $block;
      }
      // Use the original menu order even if the selected block registered first.
      $this->blocks[$site] = $catalog + ($this->blocks[$site] ?? []);
    }
    return array_values($this->blocks[$site] ?? []);
  }

  public function getBlock(string $name): ?Block
  {
    return $this->blocks[$this->siteId()][$name] ?? null;
  }

  private function siteId(): int
  {
    return function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
  }
}
