<?php
/**
 * Einfaches Hook-System (Actions & Filter) – angelehnt an Perfex/WordPress
 */

class Hook
{
    /** @var array<string, array<int, array{callback: callable, priority: int}>> */
    private static $actions = [];

    /** @var array<string, array<int, array{callback: callable, priority: int}>> */
    private static $filters = [];

    public static function addAction(string $tag, callable $callback, int $priority = 10): void
    {
        self::$actions[$tag][$priority][] = ['callback' => $callback, 'priority' => $priority];
        ksort(self::$actions[$tag]);
    }

    public static function doAction(string $tag, ...$args): void
    {
        if (empty(self::$actions[$tag])) {
            return;
        }
        foreach (self::$actions[$tag] as $priorityGroup) {
            foreach ($priorityGroup as $hook) {
                call_user_func_array($hook['callback'], $args);
            }
        }
    }

    public static function addFilter(string $tag, callable $callback, int $priority = 10): void
    {
        self::$filters[$tag][$priority][] = ['callback' => $callback, 'priority' => $priority];
        ksort(self::$filters[$tag]);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function applyFilters(string $tag, $value, ...$args)
    {
        if (empty(self::$filters[$tag])) {
            return $value;
        }
        foreach (self::$filters[$tag] as $priorityGroup) {
            foreach ($priorityGroup as $hook) {
                $value = call_user_func_array($hook['callback'], array_merge([$value], $args));
            }
        }
        return $value;
    }
}
