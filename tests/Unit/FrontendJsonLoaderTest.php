<?php

use App\Translation\FrontendJsonLoader;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;

beforeEach(function () {
    $this->files = new Filesystem;
    $this->langPath = sys_get_temp_dir().'/frontend-loader-'.uniqid();
    $this->files->makeDirectory($this->langPath, 0755, true);

    $this->writeFrontend = function (string $locale, array $messages): void {
        $this->files->makeDirectory("{$this->langPath}/{$locale}", 0755, true, true);
        $this->files->put("{$this->langPath}/{$locale}/frontend.json", json_encode($messages));
    };

    $this->translator = function (string $locale): Translator {
        $loader = new FrontendJsonLoader(
            new FileLoader($this->files, $this->langPath),
            $this->files,
            $this->langPath
        );
        $translator = new Translator($loader, $locale);
        $translator->setFallback('en-US');

        return $translator;
    };
});

afterEach(function () {
    $this->files->deleteDirectory($this->langPath);
});

it('returns messages from the active locale', function () {
    ($this->writeFrontend)('en-US', ['login.title' => 'Log in']);
    ($this->writeFrontend)('de-DE', ['login.title' => 'Anmelden']);

    expect(($this->translator)('de-DE')->get('frontend.login.title'))->toBe('Anmelden');
});

it('falls back to en-US for each missing key', function () {
    ($this->writeFrontend)('en-US', ['login.title' => 'Log in', 'login.submit' => 'Submit']);
    ($this->writeFrontend)('de-DE', ['login.title' => 'Anmelden']);

    $translator = ($this->translator)('de-DE');

    expect($translator->get('frontend.login.title'))->toBe('Anmelden')
        ->and($translator->get('frontend.login.submit'))->toBe('Submit');
});

it('falls back to en-US when the locale has no frontend file', function () {
    ($this->writeFrontend)('en-US', ['login.title' => 'Log in']);

    expect(($this->translator)('fr-FR')->get('frontend.login.title'))->toBe('Log in');
});

it('falls back to en-US for blank values', function () {
    ($this->writeFrontend)('en-US', ['login.title' => 'Log in']);
    ($this->writeFrontend)('de-DE', ['login.title' => '  ']);

    expect(($this->translator)('de-DE')->get('frontend.login.title'))->toBe('Log in');
});

it('converts vue-i18n placeholders to Laravel placeholders', function () {
    ($this->writeFrontend)('en-US', ['welcome' => 'Hello {name}, you have {count} posts']);

    expect(($this->translator)('en-US')->get('frontend.welcome', ['name' => 'Ada', 'count' => 3]))
        ->toBe('Hello Ada, you have 3 posts');
});

it('resolves flat dotted keys as exact keys', function () {
    ($this->writeFrontend)('en-US', [
        'login.title' => 'Log in',
        'login' => 'Login',
    ]);

    $loaded = (new FrontendJsonLoader(
        new FileLoader($this->files, $this->langPath),
        $this->files,
        $this->langPath
    ))->load('en-US', 'frontend');

    expect($loaded)->toBe(['login.title' => 'Log in', 'login' => 'Login'])
        ->and(($this->translator)('en-US')->get('frontend.login.title'))->toBe('Log in');
});

it('delegates other groups to the wrapped loader', function () {
    $this->files->makeDirectory("{$this->langPath}/en-US", 0755, true, true);
    $this->files->put("{$this->langPath}/en-US/custom.php", "<?php\nreturn ['hi' => 'Hi'];\n");

    expect(($this->translator)('en-US')->get('custom.hi'))->toBe('Hi');
});

it('ignores unsafe locale names', function () {
    $loader = new FrontendJsonLoader(
        new FileLoader($this->files, $this->langPath),
        $this->files,
        $this->langPath
    );

    expect($loader->load('../x', 'frontend'))->toBe([]);
});
