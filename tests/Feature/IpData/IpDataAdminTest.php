<?php

use App\Jobs\IpDataPipeline\ImportIpDataset;
use App\Models\IpDataset;
use App\Models\User;
use App\Services\IpDataImportService;
use App\Services\RegistrationBlockService;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Cache::flush();

    $this->ipdStorage = sys_get_temp_dir().'/pf-ipd-admin-'.Str::random(16);
    mkdir($this->ipdStorage, 0755, true);
    $this->app->useStoragePath($this->ipdStorage);
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->ipdStorage);
});

function ipdAdmin(): User
{
    return User::factory()->create(['is_admin' => true])->refresh();
}

function ipdAdminCsv(string $contents): string
{
    $dir = storage_path('ipd-sources');

    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $path = $dir.'/'.Str::random(16).'.csv';
    file_put_contents($path, $contents);

    return $path;
}

function ipdAdminFinish(IpDataset $dataset): IpDataset
{
    $slices = 0;

    while (! IpDataImportService::importSlice($dataset)) {
        if (++$slices > 100) {
            throw new RuntimeException("Import of dataset {$dataset->id} did not finish.");
        }
    }

    return $dataset->refresh();
}

function ipdAdminImport(string $contents): IpDataset
{
    $dataset = ipdAdminFinish(IpDataImportService::stageLocal(ipdAdminCsv($contents), dispatch: false));

    expect($dataset->status)->toBe(
        IpDataset::STATUS_ACTIVE,
        "Import of {$dataset->source_name} ended as {$dataset->status}: {$dataset->error}"
    );

    return $dataset;
}

function ipdAdminData(): void
{
    ipdAdminImport("network,continent_code,country_code,country_name\n203.0.113.0/24,NA,US,United States\n");
    ipdAdminImport("network,asn,country_code,name,org,domain\n203.0.112.0/20,14061,US,DIGITALOCEAN-ASN,\"DigitalOcean, LLC\",digitalocean.com\n");
}

it('keeps ip data admin only', function () {
    actingAsAdminApi(User::factory()->create(['is_admin' => false]));

    $this->getJson('/api/v1.2/admin/ip-data')->assertForbidden();
    $this->postJson('/api/v1.2/admin/ip-data/upload')->assertForbidden();

    expect(IpDataset::count())->toBe(0);
});

it('shows datasets, lookups and top signup networks', function () {
    ipdAdminData();
    User::factory()->count(2)->create(['app_register_ip' => '203.0.113.42']);
    actingAsAdminApi(ipdAdmin());

    $data = $this->getJson('/api/v1.2/admin/ip-data')
        ->assertOk()
        ->assertJsonPath('available', fn ($available) => (bool) $available);

    expect(collect($data->json('datasets'))->whereNotNull('active')->pluck('type')->all())->toContain('asn', 'country')
        ->and(json_encode($data->json('top_networks')))->toContain('14061');

    $this->getJson('/api/v1.2/admin/ip-data/lookup?ip=203.0.113.42')
        ->assertOk()
        ->assertJsonPath('signups', 2)
        ->assertJsonPath('result.asn.number', 14061)
        ->assertJsonPath('result.asn.org', 'DigitalOcean, LLC')
        ->assertJsonPath('result.country.code', 'US');
});

it('accepts a chunked upload and queues the import', function () {
    $csv = "network,continent_code,country_code,country_name\n203.0.113.0/24,NA,US,United States\n198.51.100.0/24,AS,VN,Vietnam\n";
    $half = intdiv(strlen($csv), 2);
    $admin = actingAsAdminApi(ipdAdmin());

    $send = fn (int $offset, string $bytes, bool $final) => $this->post('/api/v1.2/admin/ip-data/upload', [
        'upload_id' => str_repeat('a', 32),
        'offset' => $offset,
        'total' => strlen($csv),
        'name' => 'ip-to-country.csv',
        'final' => $final ? 1 : 0,
        'chunk' => UploadedFile::fake()->createWithContent('chunk', $bytes),
    ]);

    $send(0, substr($csv, 0, $half), false)
        ->assertOk()
        ->assertJson(['received' => $half]);

    $send($half + 10, substr($csv, $half), true)
        ->assertStatus(409)
        ->assertJson(['expected_offset' => $half]);

    $response = $send($half, substr($csv, $half), true)->assertOk();

    expect($response->json('dataset.type'))->toBe('country');
    expect($response->json('dataset.status'))->toBe('pending');
    Queue::assertPushed(ImportIpDataset::class);

    $dataset = IpDataset::findOrFail((int) $response->json('dataset.id'));
    expect((int) $dataset->created_by)->toBe($admin->id);

    $dataset = ipdAdminFinish($dataset);

    expect($dataset->status)->toBe('active');
    expect($dataset->rows_imported)->toBe(2);

    $running = collect($this->getJson('/api/v1.2/admin/ip-data')->assertOk()->json('datasets'))->pluck('running')->filter();
    expect($running)->toBeEmpty();
});

it('rejects uploads that are not csv or zip files', function () {
    actingAsAdminApi(ipdAdmin());
    $this->post('/api/v1.2/admin/ip-data/upload', [
        'upload_id' => str_repeat('b', 32),
        'offset' => 0,
        'total' => 5,
        'name' => 'evil.php',
        'final' => 1,
        'chunk' => UploadedFile::fake()->createWithContent('chunk', '<?php'),
    ])->assertStatus(422);

    expect(IpDataset::count())->toBe(0);
});

it('lets admins cancel a running import', function () {
    $dataset = IpDataImportService::stageLocal(
        ipdAdminCsv("network,continent_code,country_code,country_name\n203.0.113.0/24,NA,US,United States\n"),
        dispatch: false
    );

    expect($dataset->status)->toBe('pending');

    actingAsAdminApi(ipdAdmin());
    $this->postJson("/api/v1.2/admin/ip-data/{$dataset->id}/cancel")->assertOk();

    expect($dataset->fresh()->status)->toBe('cancelled');
});

it('filters users by asn, country and ip', function () {
    ipdAdminData();
    $match = User::factory()->create(['username' => 'seoboost', 'app_register_ip' => '203.0.113.42']);
    User::factory()->create(['username' => 'minalens', 'app_register_ip' => '198.51.100.7']);

    expect((int) $match->fresh()->signup_asn)->toBe(14061);

    actingAsAdminApi(ipdAdmin());

    foreach (['q=asn:AS14061', 'q=asn:14061', 'q=country:us', 'q=ip:203.0.113.42', 'network=14061', 'country=US'] as $query) {
        $names = $this->getJson('/api/v1.2/admin/users?'.$query)->assertOk()->collect('data')->pluck('username')->all();

        expect($names)->toBe(['seoboost']);
    }
});

it('shows the signup network and similar signups on the user page', function () {
    ipdAdminData();
    $user = User::factory()->create(['username' => 'seoboost', 'app_register_ip' => '203.0.113.42']);
    User::factory()->create(['username' => 'bestcasino', 'app_register_ip' => '203.0.113.42']);

    actingAsAdminApi(ipdAdmin());

    $detail = $this->getJson("/api/v1.2/admin/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('signup.asn', 14061);

    expect($detail->json('signup.network'))->toContain('AS14061')
        ->and($detail->json('similar.asn'))->toBe(14061)
        ->and($detail->json('similar.week'))->toBe(1);
});

it('adds signup networks to the user list', function () {
    ipdAdminData();
    User::factory()->create(['username' => 'seoboost', 'app_register_ip' => '203.0.113.42']);
    actingAsAdminApi(ipdAdmin());

    $row = $this->getJson('/api/v1.2/admin/users?q=seoboost')->assertOk()->json('data.0');

    expect(json_encode($row))->toContain('14061');
});

it('blocks signups by asn and country through the registration guard', function () {
    config([
        'pixelfed.open_registration' => true,
        'pixelfed.max_users' => 1000,
        'instance.enable_cc' => false,
    ]);

    ipdAdminData();

    expect(RegistrationBlockService::ipBlocked('203.0.113.42', false))->toBeFalse();

    RegistrationBlockService::store('asn', 'exact', 'AS14061');
    expect(RegistrationBlockService::ipBlocked('203.0.112.9', false))->toBeTrue();
    expect(RegistrationBlockService::ipBlocked('198.51.100.9', false))->toBeFalse();

    RegistrationBlockService::store('country', 'wildcard', 'us');
    expect(RegistrationBlockService::check(ip: '203.0.113.42', record: false)['type'])->toBe('asn');

    $this->get('/register')->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.42'])->get('/register')->assertForbidden();
});
