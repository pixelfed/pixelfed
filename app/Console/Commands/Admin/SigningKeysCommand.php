<?php

namespace App\Console\Commands\Admin;

use App\Models\ActorKey;
use App\Models\Profile;
use App\Services\ActorKeyService;
use App\Util\ActivityPub\Signatures\SignatureAlgorithm;
use App\Util\ActivityPub\Signatures\SignatureNegotiator;
use Illuminate\Console\Command;
use Throwable;

class SigningKeysCommand extends Command
{
    protected $signature = 'app:signing-keys
        {action=status : status, generate, rotate, revoke or host}
        {--algorithm= : ed25519, ml-dsa-44, ml-dsa-65 or ml-dsa-87, defaults to the configured signing algorithm}
        {--user= : only this local username}
        {--instance : the instance actor}
        {--all : every active local account}
        {--chunk=200 : accounts per batch with --all}
        {--host= : host: remote host to show or reset}
        {--reset : host: forget the remembered signature format}
        {--force : skip confirmations}';

    protected $description = 'Manage HTTP signature keys (Ed25519, ML-DSA) and RFC 9421 negotiation state';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'status' => $this->status(),
            'generate' => $this->generate(false),
            'rotate' => $this->generate(true),
            'revoke' => $this->revoke(),
            'host' => $this->host(),
            default => $this->unknown(),
        };
    }

    protected function unknown(): int
    {
        $this->error('Unknown action. Use status, generate, rotate, revoke or host.');

        return self::FAILURE;
    }

    protected function status(): int
    {
        $algorithm = SignatureNegotiator::algorithm();

        $this->table(['Setting', 'Value'], [
            ['Outgoing format', SignatureNegotiator::defaultFormat()->value],
            ['RFC 9421 algorithm', $algorithm->value.($algorithm->isSupported() ? '' : ' (unsupported here, RSA is used)')],
            ['Fallback on 400/401', (bool) config('federation.activitypub.http_signatures.fallback', true) ? 'yes' : 'no'],
            ['Generate keys on demand', (bool) config('federation.activitypub.http_signatures.generate_keys', true) ? 'yes' : 'no'],
            ['Accepted algorithms', implode(', ', array_map(fn (SignatureAlgorithm $a) => $a->value, SignatureNegotiator::acceptedAlgorithms()))],
            ['PHP OpenSSL', OPENSSL_VERSION_TEXT],
        ]);

        $rows = [];

        foreach (SignatureAlgorithm::cases() as $case) {
            if (! $case->isGeneratable()) {
                continue;
            }

            $rows[] = [
                $case->value,
                $case->isSupported() ? 'yes' : 'no',
                ActorKey::where('algorithm', $case->value)->whereNotNull('private_key')->whereNotNull('profile_id')->whereNull('revoked_at')->count(),
                ActorKeyService::localKey(null, $case) ? 'yes' : 'no',
                ActorKey::where('algorithm', $case->value)->whereNull('private_key')->count(),
            ];
        }

        $this->table(['Algorithm', 'Supported', 'Local accounts', 'Instance actor', 'Remote keys'], $rows);

        return self::SUCCESS;
    }

    protected function generate(bool $rotate): int
    {
        $algorithm = $this->algorithm();

        if (! $algorithm) {
            return self::FAILURE;
        }

        if (! $this->hasTarget()) {
            return self::FAILURE;
        }

        if ($rotate && ! $this->option('force') && ! $this->confirm('Rotate '.$algorithm->value.' keys? Remote servers will refetch the new keys.', true)) {
            return self::FAILURE;
        }

        $created = 0;
        $failed = 0;

        if ($this->option('instance')) {
            $this->generateFor(null, $algorithm, $rotate, $created, $failed);
        }

        if ($username = $this->option('user')) {
            $profile = $this->localProfile((string) $username);

            if (! $profile) {
                return self::FAILURE;
            }

            $this->generateFor($profile, $algorithm, $rotate, $created, $failed);
        }

        if ($this->option('all')) {
            $query = $this->localProfiles();
            $bar = $this->output->createProgressBar((clone $query)->count());
            $bar->start();

            $query->chunkById(max(1, (int) $this->option('chunk')), function ($profiles) use ($algorithm, $rotate, &$created, &$failed, $bar): void {
                foreach ($profiles as $profile) {
                    $this->generateFor($profile, $algorithm, $rotate, $created, $failed, true);
                    $bar->advance();
                }
            });

            $bar->finish();
            $this->newLine();
        }

        $this->info("{$algorithm->value}: {$created} key(s) ".($rotate ? 'rotated' : 'created').", {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function revoke(): int
    {
        $algorithm = $this->option('algorithm') ? $this->algorithm() : null;

        if ($this->option('algorithm') && ! $algorithm) {
            return self::FAILURE;
        }

        if (! $this->hasTarget()) {
            return self::FAILURE;
        }

        $scope = $algorithm ? $algorithm->value : 'all Ed25519 and ML-DSA';

        if (! $this->option('force') && ! $this->confirm("Delete {$scope} signing keys? Signing falls back to the RSA main key.", false)) {
            return self::FAILURE;
        }

        $count = 0;

        if ($this->option('instance')) {
            $count += ActorKeyService::revoke(null, $algorithm);
        }

        if ($username = $this->option('user')) {
            $profile = $this->localProfile((string) $username);

            if (! $profile) {
                return self::FAILURE;
            }

            $count += ActorKeyService::revoke($profile, $algorithm);
        }

        if ($this->option('all')) {
            $this->localProfiles()->chunkById(max(1, (int) $this->option('chunk')), function ($profiles) use ($algorithm, &$count): void {
                foreach ($profiles as $profile) {
                    $count += ActorKeyService::revoke($profile, $algorithm);
                }
            });
        }

        $this->info("Deleted {$count} key(s).");

        return self::SUCCESS;
    }

    protected function host(): int
    {
        $host = SignatureNegotiator::host((string) $this->option('host'));

        if ($host === null) {
            $this->error('Pass --host=example.org');

            return self::FAILURE;
        }

        if ($this->option('reset')) {
            SignatureNegotiator::forget($host);
            $this->info("{$host} will use the default format (".SignatureNegotiator::defaultFormat()->value.') again.');

            return self::SUCCESS;
        }

        $this->line($host.': '.SignatureNegotiator::preferred('https://'.$host.'/')->value);

        return self::SUCCESS;
    }

    protected function generateFor(?Profile $profile, SignatureAlgorithm $algorithm, bool $rotate, int &$created, int &$failed, bool $quiet = false): void
    {
        $label = $profile ? '@'.$profile->username : 'instance actor';

        try {
            $existing = ActorKeyService::localKey($profile, $algorithm);

            if ($existing && ! $rotate) {
                if (! $quiet) {
                    $this->line("{$label}: already has {$existing->key_id}");
                }

                return;
            }

            $key = ActorKeyService::generate($profile, $algorithm, $rotate);
            $created++;

            if (! $quiet) {
                $this->line("{$label}: {$key->key_id}");
            }
        } catch (Throwable $e) {
            $failed++;
            $this->error("{$label}: ".$e->getMessage());
        }
    }

    protected function algorithm(): ?SignatureAlgorithm
    {
        $value = $this->option('algorithm');
        $algorithm = $value ? SignatureAlgorithm::tryFrom(strtolower((string) $value)) : SignatureNegotiator::algorithm();

        if (! $algorithm || ! $algorithm->isGeneratable()) {
            $this->error('Choose a generatable algorithm with --algorithm: ed25519, ml-dsa-44, ml-dsa-65 or ml-dsa-87. RSA keys are the existing main keys.');

            return null;
        }

        if (! $algorithm->isSupported()) {
            $this->error($algorithm->value.' is not supported by this PHP build ('.OPENSSL_VERSION_TEXT.'). ML-DSA needs OpenSSL 3.5 or newer.');

            return null;
        }

        return $algorithm;
    }

    protected function hasTarget(): bool
    {
        if ($this->option('instance') || $this->option('user') || $this->option('all')) {
            return true;
        }

        $this->error('Choose a target: --instance, --user=<username> or --all');

        return false;
    }

    protected function localProfile(string $username): ?Profile
    {
        $profile = Profile::whereNull('domain')->where('username', $username)->first();

        if (! $profile || empty($profile->private_key)) {
            $this->error("No local account with a key pair named {$username}.");

            return null;
        }

        return $profile;
    }

    protected function localProfiles()
    {
        return Profile::whereNull('domain')
            ->whereNull('status')
            ->whereNotNull('private_key')
            ->where('private_key', '!=', '');
    }
}
