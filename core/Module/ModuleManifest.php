<?php
/**
 * Liest und validiert module.json
 */

class ModuleManifest
{
    /** @var array<string, mixed> */
    public $data = [];

    /** @var string */
    public $path = '';

    /** @var string */
    public $slug = '';

    public static function fromPath(string $modulePath): ?self
    {
        $jsonFile = rtrim($modulePath, '/\\') . '/module.json';
        if (!is_file($jsonFile)) {
            return null;
        }

        $raw = file_get_contents($jsonFile);
        if ($raw === false) {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return null;
        }

        $m = new self();
        $m->path = rtrim($modulePath, '/\\');
        $m->slug = (string) ($data['slug'] ?? basename($m->path));
        $m->data = $data;
        return $m;
    }

    public function get(string $key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    public function name(): string
    {
        return (string) $this->get('name', $this->slug);
    }

    public function version(): string
    {
        return (string) $this->get('version', '1.0.0');
    }

    public function permissionKey(): string
    {
        return (string) $this->get('permission_key', $this->slug);
    }

    public function isBundled(): bool
    {
        return (bool) $this->get('bundled', false);
    }

    /** @return array<string, mixed>|null */
    public function menu(): ?array
    {
        $menu = $this->get('menu');
        return is_array($menu) ? $menu : null;
    }

    public function menuRoute(): string
    {
        $menu = $this->menu();
        if ($menu && !empty($menu['route'])) {
            return (string) $menu['route'];
        }
        $prefix = strpos($this->path, DIRECTORY_SEPARATOR . 'addons' . DIRECTORY_SEPARATOR) !== false
            ? 'modules/addons/' . $this->slug . '/index.php'
            : 'modules/' . $this->slug . '/index.php';
        return $prefix;
    }

    public function validate(): array
    {
        $errors = [];
        if ($this->slug === '' || !preg_match('/^[a-z][a-z0-9_]*$/', $this->slug)) {
            $errors[] = 'Ungültiger Slug (nur Kleinbuchstaben, Zahlen, Unterstrich; muss mit Buchstabe beginnen).';
        }
        if ($this->name() === '') {
            $errors[] = 'name fehlt in module.json';
        }
        return $errors;
    }
}
