<?php

namespace App\Translation;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Filesystem\Filesystem;

/**
 * Exposes lang/<locale>/frontend.json as the `frontend` translation group.
 *
 * Messages use vue-i18n `{name}` placeholders on disk and are converted to
 * Laravel `:name` placeholders on load. Every other group is delegated to
 * the wrapped loader.
 */
class FrontendJsonLoader implements Loader
{
    public const GROUP = 'frontend';

    public function __construct(
        protected Loader $inner,
        protected Filesystem $files,
        protected string $langPath
    ) {}

    public function load($locale, $group, $namespace = null)
    {
        if ($group !== self::GROUP || ($namespace !== null && $namespace !== '*')) {
            return $this->inner->load($locale, $group, $namespace);
        }

        return $this->loadFrontendFile((string) $locale);
    }

    public function addNamespace($namespace, $hint)
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->inner->namespaces();
    }

    /**
     * @return array<string, string>
     */
    protected function loadFrontendFile(string $locale): array
    {
        if ($locale === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $locale)) {
            return [];
        }

        $path = "{$this->langPath}/{$locale}/frontend.json";

        if (! $this->files->exists($path)) {
            return [];
        }

        $decoded = json_decode($this->files->get($path), true);

        if (! is_array($decoded)) {
            return [];
        }

        $messages = [];

        foreach ($decoded as $key => $value) {
            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $messages[(string) $key] = preg_replace('/\{(\w+)\}/', ':$1', $value);
        }

        return $messages;
    }
}
