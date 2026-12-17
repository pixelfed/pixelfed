<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\IpDataset;
use App\Models\User;
use App\Services\IpDataImportService;
use App\Services\IpDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class IpDataController extends AdminApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        return $this->json($this->payload());
    }

    public function lookup(Request $request): JsonResponse
    {
        $this->staff($request, 'settings');

        $data = $request->validate([
            'ip' => 'required|string|max:64',
        ]);

        $ip = trim($data['ip']);

        abort_if(IpDataService::key($ip) === null, 422, 'That is not an IP address.');

        return $this->json([
            'ip' => $ip,
            'result' => IpDataService::lookup($ip),
            'signups' => User::query()->where('app_register_ip', $ip)->count(),
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $data = $request->validate([
            'upload_id' => 'required|string|min:16|max:64',
            'offset' => 'required|integer|min:0',
            'total' => 'required|integer|min:1|max:'.IpDataImportService::MAX_UPLOAD,
            'name' => 'required|string|max:255',
            'final' => 'required|boolean',
            'chunk' => 'required|file|max:'.(int) ceil(IpDataImportService::CHUNK_MAX / 1024 + 64),
        ]);

        try {
            if ((int) $data['offset'] === 0) {
                IpDataImportService::cleanupUploads();
            }

            $result = IpDataImportService::receiveChunk(
                (string) $data['upload_id'],
                (int) $data['offset'],
                (int) $data['total'],
                (string) $data['name'],
                $request->file('chunk'),
                (bool) $data['final'],
                (int) $actor->id,
            );
        } catch (InvalidArgumentException $e) {
            return $this->json(['message' => $e->getMessage()], 422);
        }

        if ($result['expected_offset'] !== null) {
            return $this->json($result, 409);
        }

        if ($result['dataset']) {
            $this->audit($actor, 'ip_data.upload', 'ip_dataset', (int) $result['dataset']['id'], ['name' => (string) $data['name']]);
        }

        return $this->json($result);
    }

    public function cancel(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'settings', true);

        $dataset = IpDataset::query()->findOrFail((int) $id);
        $cancelled = IpDataImportService::cancel($dataset, 'Cancelled by @'.$actor->username.'.');

        abort_unless($cancelled, 422, 'That import already finished.');

        $this->audit($actor, 'ip_data.cancel', 'ip_dataset', (int) $dataset->id);

        return $this->json($this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $datasets = [];

        foreach (IpDataService::datasets() as $type => $pair) {
            $datasets[] = [
                'type' => $type,
                'active' => $pair['active']?->toApi(),
                'running' => $pair['running']?->toApi(),
            ];
        }

        return [
            'datasets' => $datasets,
            'available' => IpDataService::available(),
            'history' => IpDataset::query()
                ->with('creator:id,username')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(fn (IpDataset $dataset) => $dataset->toApi() + ['by' => $dataset->creator?->username])
                ->values()
                ->all(),
            'top_networks' => IpDataService::topSignups('signup_asn', 7),
            'chunk_size' => IpDataImportService::chunkSize(),
            'chunk_min' => IpDataImportService::CHUNK_MIN,
            'max_upload' => IpDataImportService::MAX_UPLOAD,
            'zip' => IpDataImportService::zipSupported(),
            'columns' => IpDataImportService::HEADER_HELP,
            'attribution' => IpDataService::ATTRIBUTION_URL,
        ];
    }
}
