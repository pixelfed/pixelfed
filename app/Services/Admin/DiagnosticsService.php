<?php

namespace App\Services\Admin;

use App\Models\InstanceActor;
use App\Services\Federation\FederationPolicy;
use App\Services\Federation\SignedFetchPolicy;
use App\Services\Internal\SoftwareUpdateService;
use App\Services\PublicContentService;
use App\Services\WebUiBuildService;
use App\Util\Media\ImageDriverManager;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Jcupitt\Vips\Config;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Throwable;

class DiagnosticsService
{
    public const CACHE_KEY = 'pf:admin:diagnostics:v1';

    public const SCHEDULER_KEY = 'pf:diagnostics:scheduler';

    private const EXTENSIONS = ['bcmath', 'ctype', 'curl', 'exif', 'fileinfo', 'intl', 'mbstring', 'openssl', 'pdo', 'redis'];

    /**
     * @return array<string, mixed>
     */
    public static function run(?string $username, bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::CACHE_KEY);
        }

        return Cache::remember(self::CACHE_KEY, 600, fn () => self::build($username));
    }

    public static function heartbeat(): void
    {
        Cache::forever(self::SCHEDULER_KEY, now()->timestamp);
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(?string $username): array
    {
        $network = self::network($username);

        return [
            'checked_at' => now()->toIso8601String(),
            'groups' => [
                ['key' => 'server', 'name' => 'Server', 'checks' => self::server()],
                ['key' => 'services', 'name' => 'Services', 'checks' => self::services()],
                ['key' => 'media', 'name' => 'Media', 'checks' => self::media()],
                ['key' => 'federation', 'name' => 'Federation', 'checks' => self::federation($network)],
            ],
            'version' => self::version(),
            'deploy' => self::deploy(),
            'config' => self::config(),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function check(string $key, string $label, string $value, string $state, ?string $hint = null, ?string $action = null): array
    {
        return compact('key', 'label', 'value', 'state', 'hint', 'action');
    }

    /**
     * @param  callable(): array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}  $fn
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function safely(string $key, string $label, callable $fn): array
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            return self::check($key, $label, 'Could not check', 'warn', mb_substr($e->getMessage(), 0, 200));
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function server(): array
    {
        $photoLimit = (int) config_cache('pixelfed.max_photo_size') * 1024;
        $upload = min(self::bytes((string) ini_get('upload_max_filesize')), self::bytes((string) ini_get('post_max_size')));
        $memory = (string) ini_get('memory_limit');
        $missing = array_values(array_filter(self::EXTENSIONS, fn (string $ext) => ! extension_loaded($ext)));
        $unwritable = array_values(array_filter(['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')], fn (string $path) => ! is_writable($path)));
        $debug = (bool) config('app.debug');

        return [
            self::check('php', 'PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.4.0', '>=') ? 'ok' : 'bad', version_compare(PHP_VERSION, '8.4.0', '>=') ? null : 'Pixelfed needs PHP 8.4 or newer.'),
            self::check('laravel', 'Laravel', app()->version(), 'ok'),
            self::webui(),
            self::safely('opcache', 'OPcache', function () {
                $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
                $on = is_array($status) && ! empty($status['opcache_enabled']);

                return self::check('opcache', 'OPcache', $on ? 'On' : 'Off', $on ? 'ok' : 'warn', $on ? null : 'Turning OPcache on makes every page faster.');
            }),
            self::check(
                'memory',
                'Memory limit',
                $memory === '-1' ? 'No limit' : self::size(self::bytes($memory)),
                $memory === '-1' || self::bytes($memory) >= 256 * 1024 * 1024 ? 'ok' : 'warn',
                $memory === '-1' || self::bytes($memory) >= 256 * 1024 * 1024 ? null : 'Media processing works best with at least 256 MB.',
            ),
            self::check(
                'upload',
                'Upload limit',
                self::size($upload),
                $photoLimit > 0 && $upload < $photoLimit ? 'bad' : 'ok',
                $photoLimit > 0 && $upload < $photoLimit ? 'Smaller than the '.self::size($photoLimit).' photo limit in Settings. Raise upload_max_filesize and post_max_size.' : null,
                $photoLimit > 0 && $upload < $photoLimit ? 'settings:media' : null,
            ),
            self::check(
                'debug',
                'Debug mode',
                $debug ? 'On' : 'Off',
                $debug && app()->environment('production') ? 'bad' : 'ok',
                $debug && app()->environment('production') ? 'Error pages can show private details. Set APP_DEBUG=false.' : null,
            ),
            self::check(
                'extensions',
                'PHP extensions',
                $missing ? 'Missing '.implode(', ', $missing) : 'All installed',
                $missing ? 'bad' : 'ok',
            ),
            self::check(
                'writable',
                'Folders',
                $unwritable ? 'Can\'t write to '.implode(', ', array_keys($unwritable)) : 'Writable',
                $unwritable ? 'bad' : 'ok',
            ),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function webui(): array
    {
        return self::safely('webui', 'Web UI build', function () {
            $built = WebUiBuildService::builtAt();

            if ($built === null) {
                return self::check('webui', 'Web UI build', 'Not built', 'bad', 'Run npm ci and npm run build in the Pixelfed folder.');
            }

            $stale = WebUiBuildService::isStale();

            return self::check(
                'webui',
                'Web UI build',
                'Built '.Carbon::createFromTimestamp($built)->diffForHumans(),
                $stale ? 'warn' : 'ok',
                $stale ? 'Files changed after the last build. Run npm ci and npm run build.' : null,
            );
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function services(): array
    {
        return [
            self::safely('database', 'Database', function () {
                $connection = DB::connection();
                $start = microtime(true);
                $connection->select('select 1');
                $ms = (int) round((microtime(true) - $start) * 1000);
                $version = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
                $driver = $connection->getDriverName();
                $name = ['mysql' => str_contains(strtolower($version), 'maria') ? 'MariaDB' : 'MySQL', 'mariadb' => 'MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite'][$driver] ?? $driver;

                return self::check('database', 'Database', $name.' '.self::shortVersion($version).', '.$ms.' ms', $ms > 200 ? 'warn' : 'ok', $ms > 200 ? 'The database is slow to answer.' : null);
            }),
            self::safely('redis', 'Redis', function () {
                $redis = Redis::connection();
                $server = (array) $redis->info('server');
                $memory = (array) $redis->info('memory');
                $server = $server['Server'] ?? $server;
                $memory = $memory['Memory'] ?? $memory;
                $version = (string) ($server['redis_version'] ?? $server['valkey_version'] ?? '');
                $used = isset($memory['used_memory']) ? self::size((int) $memory['used_memory']).' used' : '';

                return self::check('redis', 'Redis', trim(self::shortVersion($version).($used !== '' ? ', '.$used : ''), ', ') ?: 'Connected', 'ok');
            }),
            self::horizon(),
            self::scheduler(),
            self::mail(),
            self::safely('queue', 'Queue', function () {
                $driver = (string) config('queue.default');
                $failed = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();

                if ($driver === 'sync') {
                    return self::check('queue', 'Queue', 'Runs during requests', 'warn', 'Use Redis with Horizon so slow work runs in the background.');
                }

                return self::check(
                    'queue',
                    'Failed jobs',
                    $failed ? number_format($failed).' in the last hour' : 'None in the last hour',
                    $failed > 0 ? 'warn' : 'ok',
                    null,
                    $failed > 0 ? 'queues' : null,
                );
            }),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function horizon(): array
    {
        return self::safely('horizon', 'Horizon', function () {
            if (! app()->bound(MasterSupervisorRepository::class)) {
                return self::check('horizon', 'Horizon', 'Not installed', 'warn');
            }

            $masters = app(MasterSupervisorRepository::class)->all();

            if (! $masters) {
                return self::check('horizon', 'Horizon', 'Not running', 'bad', 'Nothing in the background is running. Start Horizon with php artisan horizon.', 'queues');
            }

            $processes = 0;

            foreach (app(SupervisorRepository::class)->all() as $supervisor) {
                foreach ((array) ($supervisor->processes ?? []) as $count) {
                    $processes += (int) $count;
                }
            }

            $paused = collect($masters)->contains(fn ($master) => ($master->status ?? '') === 'paused');

            return self::check(
                'horizon',
                'Horizon',
                $paused ? 'Paused' : $processes.' '.($processes === 1 ? 'worker' : 'workers').' running',
                $paused ? 'warn' : 'ok',
                $paused ? 'Jobs wait until Horizon is resumed.' : null,
                $paused ? 'queues' : null,
            );
        });
    }

    /**
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function scheduler(): array
    {
        $last = Cache::get(self::SCHEDULER_KEY);

        if (! $last) {
            return self::check('scheduler', 'Scheduler', 'Has not run yet', 'bad', 'Add the cron entry that runs php artisan schedule:run every minute.');
        }

        $at = Carbon::createFromTimestamp((int) $last);
        $stale = $at->lt(now()->subMinutes(3));

        return self::check(
            'scheduler',
            'Scheduler',
            'Ran '.$at->diffForHumans(),
            $stale ? 'bad' : 'ok',
            $stale ? 'Check the cron entry that runs php artisan schedule:run every minute.' : null,
        );
    }

    /**
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function mail(): array
    {
        return self::safely('mail', 'Mail', function () {
            $mailer = (string) config('mail.default');
            $transport = (string) config('mail.mailers.'.$mailer.'.transport', $mailer);

            if (in_array($transport, ['log', 'array'], true)) {
                return self::check('mail', 'Mail', 'Only logged', 'warn', 'Emails are written to the log and never sent.', 'settings:email');
            }

            if ($transport !== 'smtp') {
                return self::check('mail', 'Mail', 'Sent through '.$transport, 'ok');
            }

            $host = (string) config('mail.mailers.'.$mailer.'.host');
            $port = (int) config('mail.mailers.'.$mailer.'.port');
            $scheme = (string) config('mail.mailers.'.$mailer.'.scheme');
            $prefix = $scheme === 'smtps' || (string) config('mail.mailers.'.$mailer.'.encryption') === 'ssl' || $port === 465 ? 'ssl://' : '';
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client($prefix.$host.':'.$port, $errno, $errstr, 4);

            if (! $socket) {
                return self::check('mail', 'Mail', 'Connection refused', 'bad', $host.' did not answer on port '.$port.($errstr !== '' ? ': '.$errstr : '.'), 'settings:email');
            }

            fclose($socket);

            return self::check('mail', 'Mail', $host.' answers', 'ok');
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function media(): array
    {
        $cloud = (bool) config_cache('pixelfed.cloud_storage');

        return [
            self::check('storage', 'Storage', $cloud ? 'Cloud ('.(string) config('filesystems.cloud').')' : 'This server', 'ok'),
            self::safely('disk', 'Local disk', function () {
                $free = (float) disk_free_space(storage_path());
                $total = (float) disk_total_space(storage_path());
                $used = max(0, $total - $free);
                $low = $total > 0 && ($free / $total < 0.1 || $free < 5 * 1024 ** 3);

                return self::check('disk', 'Local disk', self::size((int) $used).' of '.self::size((int) $total).' used', $low ? 'warn' : 'ok', $low ? 'Less than 10% left. Uploads stop when the disk is full.' : null);
            }),
            self::safely('image', 'Image driver', function () {
                $driver = (string) config('image.driver', 'vips');

                [$ok, $version] = match ($driver) {
                    'imagick' => [extension_loaded('imagick'), extension_loaded('imagick') ? (string) (\Imagick::getVersion()['versionString'] ?? '') : ''],
                    'vips' => [class_exists('Jcupitt\\Vips\\Config'), class_exists('Jcupitt\\Vips\\Config') ? (string) Config::version() : ''],
                    default => [extension_loaded('gd'), extension_loaded('gd') ? (string) (gd_info()['GD Version'] ?? '') : ''],
                };

                $label = ['imagick' => 'ImageMagick', 'vips' => 'libvips', 'gd' => 'GD'][$driver] ?? $driver;
                preg_match('/\d+(\.\d+)+/', $version, $match);

                if (! $ok) {
                    $fallback = collect(ImageDriverManager::candidateDrivers($driver))
                        ->first(fn ($candidate) => $candidate !== $driver && ImageDriverManager::isAvailable($candidate));

                    if ($fallback) {
                        return self::check('image', 'Image driver', $label.' missing', 'warn', 'Uploads use '.$fallback.' instead. Set IMAGE_DRIVER='.$fallback.'.');
                    }
                }

                return self::check('image', 'Image driver', $ok ? trim($label.' '.($match[0] ?? '')) : $label.' missing', $ok ? 'ok' : 'bad', $ok ? null : 'Photos can\'t be resized until '.$label.' is installed.');
            }),
            self::check(
                'ffmpeg',
                'ffmpeg',
                self::binary((string) config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg')) ? 'Found' : 'Not found',
                self::binary((string) config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg')) ? 'ok' : 'warn',
                self::binary((string) config('laravel-ffmpeg.ffmpeg.binaries', 'ffmpeg')) ? null : 'Videos can\'t be processed without ffmpeg.',
            ),
            self::check('optimize', 'Image optimizing', config_cache('pixelfed.optimize_image') ? 'On' : 'Off', 'info'),
        ];
    }

    /**
     * @param  array<string, mixed>  $network
     * @return array<int, array<string, mixed>>
     */
    private static function federation(array $network): array
    {
        $activitypub = (bool) config_cache('federation.activitypub.enabled');
        $keys = (file_exists(storage_path('oauth-public.key')) || config('passport.public_key'))
            && (file_exists(storage_path('oauth-private.key')) || config('passport.private_key'));

        return [
            $network['cert'],
            $network['webfinger'],
            $network['nodeinfo'],
            self::check('activitypub', 'ActivityPub', $activitypub ? 'On' : 'Off', 'info'),
            self::check('signed', 'Signed requests', SignedFetchPolicy::serverWide() ? 'Required' : 'Optional', 'info'),
            self::check('island', 'Island mode', FederationPolicy::island() ? 'On' : 'Off', 'info'),
            self::check('restricted', 'Account required', PublicContentService::restricted() ? 'On' : 'Off', 'info'),
            $network['actor'],
            self::check('oauth', 'App sign in keys', $keys ? 'Present' : 'Missing', $keys ? 'ok' : 'bad', $keys ? null : 'Run php artisan passport:keys so apps can sign in.'),
        ];
    }

    /**
     * @return array<string, array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}>
     */
    private static function network(?string $username): array
    {
        $domain = (string) config('pixelfed.domain.app');
        $base = 'https://'.$domain;
        $username = $username ?: 'admin';

        try {
            $responses = Http::pool(fn (Pool $pool) => [
                $pool->as('webfinger')->timeout(5)->connectTimeout(3)->acceptJson()->get($base.'/.well-known/webfinger', ['resource' => 'acct:'.$username.'@'.$domain]),
                $pool->as('nodeinfo')->timeout(5)->connectTimeout(3)->acceptJson()->get($base.'/.well-known/nodeinfo'),
                $pool->as('actor')->timeout(5)->connectTimeout(3)->withHeaders(['Accept' => 'application/activity+json'])->get($base.'/i/actor'),
            ]);
        } catch (Throwable) {
            $responses = [];
        }

        $reachable = function (string $key) use ($responses): bool {
            $response = $responses[$key] ?? null;

            return $response instanceof Response && $response->ok() && is_array($response->json());
        };

        $actorStored = false;

        try {
            $actorStored = InstanceActor::query()->exists();
        } catch (Throwable) {
        }

        return [
            'cert' => self::cert($domain),
            'webfinger' => self::check('webfinger', 'WebFinger', $reachable('webfinger') ? 'Reachable' : 'Not reachable', $reachable('webfinger') ? 'ok' : 'bad', $reachable('webfinger') ? null : 'Other servers can\'t look up people here.'),
            'nodeinfo' => self::check('nodeinfo', 'NodeInfo', $reachable('nodeinfo') ? 'Reachable' : 'Not reachable', $reachable('nodeinfo') ? 'ok' : 'warn', $reachable('nodeinfo') ? null : 'Server lists and stats sites can\'t see this server.'),
            'actor' => self::check(
                'actor',
                'Instance actor',
                $actorStored && $reachable('actor') ? 'Reachable' : ($actorStored ? 'Not reachable' : 'Missing'),
                $actorStored && $reachable('actor') ? 'ok' : 'bad',
                $actorStored && $reachable('actor') ? null : ($actorStored ? 'Servers that require signed requests can\'t verify this server.' : 'Run php artisan instance:actor to create it.'),
            ),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, state: string, hint: string|null, action: string|null}
     */
    private static function cert(string $domain): array
    {
        return self::safely('cert', 'HTTPS certificate', function () use ($domain) {
            $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $domain]]);
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client('ssl://'.$domain.':443', $errno, $errstr, 4, STREAM_CLIENT_CONNECT, $context);

            if (! $socket) {
                return self::check('cert', 'HTTPS certificate', 'Could not check', 'warn', $errstr !== '' ? mb_substr($errstr, 0, 200) : 'This server could not reach itself over HTTPS.');
            }

            $params = stream_context_get_params($socket);
            fclose($socket);
            $cert = $params['options']['ssl']['peer_certificate'] ?? null;
            $parsed = $cert ? openssl_x509_parse($cert) : false;

            if (! is_array($parsed) || ! isset($parsed['validTo_time_t'])) {
                return self::check('cert', 'HTTPS certificate', 'Could not read', 'warn');
            }

            $until = Carbon::createFromTimestamp((int) $parsed['validTo_time_t']);
            $days = (int) floor(now()->diffInDays($until, false));

            return self::check(
                'cert',
                'HTTPS certificate',
                'Valid until '.$until->format('F j'),
                $days < 0 ? 'bad' : ($days < 14 ? 'warn' : 'ok'),
                $days < 14 ? ($days < 0 ? 'Expired. Other servers stop talking to this one.' : 'Expires in '.max(0, $days).' days. Check that renewal works.') : null,
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function version(): array
    {
        try {
            $update = SoftwareUpdateService::get();
        } catch (Throwable) {
            $update = ['current' => config('pixelfed.version'), 'latest' => ['version' => null, 'url' => null, 'published_at' => null], 'running_latest' => null];
        }

        return [
            'current' => (string) config('pixelfed.version'),
            'commit' => self::commit(),
            'latest' => $update['latest']['version'] ?? null,
            'latest_url' => $update['latest']['url'] ?? null,
            'latest_at' => $update['latest']['published_at'] ?? null,
            'running_latest' => $update['running_latest'] ?? null,
        ];
    }

    private static function commit(): ?string
    {
        try {
            $head = @file_get_contents(base_path('.git/HEAD'));

            if (! is_string($head)) {
                return null;
            }

            $head = trim($head);

            if (str_starts_with($head, 'ref: ')) {
                $ref = substr($head, 5);
                $sha = @file_get_contents(base_path('.git/'.$ref));

                if (! is_string($sha)) {
                    $packed = (string) @file_get_contents(base_path('.git/packed-refs'));
                    $sha = preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/m', $packed, $match) ? $match[1] : null;
                }
            } else {
                $sha = $head;
            }

            return is_string($sha) && preg_match('/^[0-9a-f]{7,40}/', trim($sha)) ? substr(trim($sha), 0, 7) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{at: string|null}
     */
    private static function deploy(): array
    {
        $file = base_path('vendor/composer/installed.json');
        $time = is_file($file) ? @filemtime($file) : false;

        return ['at' => $time ? Carbon::createFromTimestamp($time)->toIso8601String() : null];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private static function config(): array
    {
        $flag = fn ($value) => $value ? 'true' : 'false';
        $text = fn ($value) => is_array($value) ? implode(',', array_map('strval', $value)) : (string) $value;

        return [
            ['App', 'APP_NAME', $text(config_cache('app.name'))],
            ['App', 'APP_ENV', $text(config('app.env'))],
            ['App', 'APP_DEBUG', $flag(config('app.debug'))],
            ['App', 'APP_URL', $text(config('app.url'))],
            ['App', 'APP_DOMAIN', $text(config('pixelfed.domain.app'))],
            ['App', 'ADMIN_DOMAIN', $text(config('pixelfed.domain.admin'))],
            ['App', 'APP_LOCALE', $text(config('app.locale'))],
            ['App', 'SESSION_DOMAIN', $text(config('session.domain'))],
            ['Drivers', 'DB_CONNECTION', $text(config('database.default'))],
            ['Drivers', 'REDIS_CLIENT', $text(config('database.redis.client'))],
            ['Drivers', 'CACHE_DRIVER', $text(config('cache.default'))],
            ['Drivers', 'QUEUE_DRIVER', $text(config('queue.default'))],
            ['Drivers', 'SESSION_DRIVER', $text(config('session.driver'))],
            ['Drivers', 'SESSION_LIFETIME', $text(config('session.lifetime'))],
            ['Drivers', 'MAIL_MAILER', $text(config('mail.default'))],
            ['Drivers', 'BROADCAST_DRIVER', $text(config('broadcasting.default'))],
            ['Drivers', 'IMAGE_DRIVER', $text(config('image.driver'))],
            ['Federation', 'ACTIVITY_PUB', $flag(config_cache('federation.activitypub.enabled'))],
            ['Federation', 'AUTHORIZED_FETCH', $flag(config_cache('federation.activitypub.authorized_fetch'))],
            ['Federation', 'AP_ISLAND_MODE', $flag(config_cache('federation.activitypub.island'))],
            ['Federation', 'RESTRICTED_INSTANCE', $flag(config_cache('instance.restricted.enabled'))],
            ['Federation', 'AP_INBOX', $flag(config('federation.activitypub.inbox'))],
            ['Federation', 'AP_OUTBOX', $flag(config('federation.activitypub.outbox'))],
            ['Federation', 'AP_SHAREDINBOX', $flag(config('federation.activitypub.sharedInbox'))],
            ['Federation', 'CUSTOM_EMOJI', $flag(config_cache('federation.custom_emoji.enabled'))],
            ['Pixelfed', 'OPEN_REGISTRATION', $flag(config_cache('pixelfed.open_registration'))],
            ['Pixelfed', 'ENFORCE_EMAIL_VERIFICATION', $flag(config_cache('pixelfed.enforce_email_verification'))],
            ['Pixelfed', 'MAX_PHOTO_SIZE', $text(config_cache('pixelfed.max_photo_size'))],
            ['Pixelfed', 'MAX_ALBUM_LENGTH', $text(config_cache('pixelfed.max_album_length'))],
            ['Pixelfed', 'MAX_ALBUM_VIDEOS', $text(config_cache('pixelfed.max_album_videos'))],
            ['Pixelfed', 'MEDIA_TYPES', $text(config_cache('pixelfed.media_types'))],
            ['Pixelfed', 'IMAGE_QUALITY', $text(config_cache('pixelfed.image_quality'))],
            ['Pixelfed', 'PF_OPTIMIZE_IMAGES', $flag(config_cache('pixelfed.optimize_image'))],
            ['Pixelfed', 'PF_OPTIMIZE_VIDEOS', $flag(config_cache('pixelfed.optimize_video'))],
            ['Pixelfed', 'PF_ENABLE_CLOUD', $flag(config_cache('pixelfed.cloud_storage'))],
            ['Pixelfed', 'LIMIT_ACCOUNT_SIZE', $flag(config_cache('pixelfed.enforce_account_limit'))],
            ['Pixelfed', 'OAUTH_ENABLED', $flag(config_cache('pixelfed.oauth_enabled'))],
            ['Pixelfed', 'OAUTH_OPEN_APPS', $flag(config_cache('instance.oauth.open_apps'))],
            ['Pixelfed', 'OAUTH_REVIEW_APPS', $flag(config_cache('instance.oauth.review_apps'))],
            ['Pixelfed', 'IMPORT_INSTAGRAM', $flag(config_cache('pixelfed.import.instagram.enabled'))],
            ['Pixelfed', 'PF_BOUNCER_ENABLED', $flag(config_cache('pixelfed.bouncer.enabled'))],
            ['Pixelfed', 'CAPTCHA_ENABLED', $flag(config_cache('captcha.enabled'))],
            ['Pixelfed', 'TRUST_PROXIES', $text(config('trustedproxy.proxies'))],
        ];
    }

    private static function binary(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        if (str_contains($name, '/')) {
            return is_file($name) && is_executable($name);
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            if ($dir !== '' && is_file($dir.'/'.$name) && is_executable($dir.'/'.$name)) {
                return true;
            }
        }

        return false;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '-1') {
            return PHP_INT_MAX;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return (int) match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function size(int $bytes): string
    {
        if ($bytes === PHP_INT_MAX) {
            return 'No limit';
        }

        foreach (['TB' => 1024 ** 4, 'GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $unit => $size) {
            if ($bytes >= $size) {
                $value = $bytes / $size;

                return ($value >= 10 ? (string) round($value) : rtrim(rtrim(number_format($value, 1), '0'), '.')).' '.$unit;
            }
        }

        return $bytes.' B';
    }

    private static function shortVersion(string $version): string
    {
        return preg_match('/\d+\.\d+(\.\d+)?/', $version, $match) ? $match[0] : $version;
    }
}
