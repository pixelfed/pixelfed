<?php

namespace App\Services\Groups\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\Autolink\UrlAutolinkParser;
use League\CommonMark\Extension\ExtensionInterface;

class UrlAutolinkExtension implements ExtensionInterface
{
    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addInlineParser(new UrlAutolinkParser(['http', 'https'], 'https'));
    }
}
