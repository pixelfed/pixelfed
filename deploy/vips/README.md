# Restrict libvips operations

Use native libvips 8.13 or later. This policy disables operations that the
installed build marks as untrusted. It can disable SVG and other formats.
It does not impose limits on pixel count, file size, worker memory or time.

## Docker Compose

The Compose change sets the flag on the web, Horizon and scheduler services.
Recreate all three on staging. The check below verifies the launch environment
and library version in each container. Test the actual web and queue processes
with representative uploads as well.

```sh
docker compose config --quiet
docker compose up -d --force-recreate pixelfed horizon scheduler
for service in pixelfed horizon scheduler; do
    docker compose exec -T "$service" php -r '
        require "vendor/autoload.php";
        $version = \Jcupitt\Vips\Config::version();
        echo "libvips ", $version, PHP_EOL;
        exit(getenv("VIPS_BLOCK_UNTRUSTED", true) === "1"
            && version_compare($version, "8.13.0", ">=") ? 0 : 1);
    ' || exit 1
done
```

## PHP-FPM and Horizon

Configure the native environment before libvips starts. Laravel's .env
alone is insufficient for this on a typical PHP-FPM host.

* Merge the line in php-fpm-pool.conf.example into the Pixelfed pool.
  Keep other pools unchanged. Test the FPM configuration and reload FPM.
* For systemd, use horizon.conf.example as a drop-in for the existing Horizon
  service. Reload systemd and restart that service.
* For Supervisor, merge `VIPS_BLOCK_UNTRUSTED="1"` into the program's
  `environment=` line, then reread and update that program. Use one process
  manager per worker. Restart workers from the updated parent environment.
* Prefix any separate scheduler or media commands with
  `env VIPS_BLOCK_UNTRUSTED=1`. Include dedicated queue workers too.

## Before deployment

Try a normal photo, avatar and remote preview on staging. Confirm the full
image and thumbnail render after Horizon finishes. Include animated images,
HEIC, AVIF, server logos and custom emoji if you use them. Compare queue
failures and output formats with the previous release.

To roll back, remove the environment variable everywhere it was added,
then recreate or restart the affected processes. Do not set it to 0.
