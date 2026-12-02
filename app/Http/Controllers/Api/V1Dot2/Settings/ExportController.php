<?php

namespace App\Http\Controllers\Api\V1Dot2\Settings;

use App\Models\Profile;
use App\Models\Status;
use App\Transformer\ActivityPub\ProfileTransformer;
use App\Transformer\Api\StatusTransformer;
use Illuminate\Http\Request;
use League\Fractal\Manager;
use League\Fractal\Resource\Collection as FractalCollection;
use League\Fractal\Resource\Item;
use League\Fractal\Serializer\ArraySerializer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends BaseSettingsController
{
    public const TYPES = ['account', 'following', 'followers', 'statuses', 'mutes-blocks'];

    protected const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    protected const CHUNK_SIZE = 500;

    public function download(Request $request, string $type): StreamedResponse
    {
        $user = $this->authorizeRequest($request, 'read');
        $profile = $user->profile;

        abort_unless(in_array($type, self::TYPES, true), 404);

        $this->confirmPassword($request, $user);

        return match ($type) {
            'account' => $this->account($profile),
            'following' => $this->relations($profile, 'following'),
            'followers' => $this->relations($profile, 'followers'),
            'statuses' => $this->statuses($profile),
            'mutes-blocks' => $this->mutesAndBlocks($profile),
        };
    }

    protected function account(Profile $profile): StreamedResponse
    {
        $data = $this->fractal()->createData(new Item($profile, new ProfileTransformer))->toArray();

        return $this->stream('pixelfed-account.json', function () use ($data) {
            echo json_encode($data, self::JSON_FLAGS);
        });
    }

    protected function relations(Profile $profile, string $relation): StreamedResponse
    {
        return $this->stream("pixelfed-{$relation}.json", function () use ($profile, $relation) {
            $first = true;
            echo '[';
            $profile->{$relation}()
                ->chunkById(self::CHUNK_SIZE, function ($profiles) use (&$first) {
                    foreach ($profiles as $item) {
                        echo ($first ? "\n  " : ",\n  ").json_encode($item->url(), JSON_UNESCAPED_SLASHES);
                        $first = false;
                    }
                    flush();
                });
            echo $first ? ']' : "\n]";
        });
    }

    protected function statuses(Profile $profile): StreamedResponse
    {
        return $this->stream('pixelfed-statuses.json', function () use ($profile) {
            $fractal = $this->fractal();
            $first = true;
            echo '[';
            Status::whereProfileId($profile->id)
                ->chunkById(self::CHUNK_SIZE, function ($statuses) use ($fractal, &$first) {
                    $rows = $fractal->createData(new FractalCollection($statuses, new StatusTransformer))->toArray();
                    foreach ($rows['data'] ?? $rows as $row) {
                        echo ($first ? "\n" : ",\n").json_encode($row, self::JSON_FLAGS);
                        $first = false;
                    }
                    flush();
                });
            echo $first ? ']' : "\n]";
        });
    }

    protected function mutesAndBlocks(Profile $profile): StreamedResponse
    {
        $data = [
            'muted' => $profile->mutedProfileUrls()->values(),
            'blocked' => $profile->blockedProfileUrls()->values(),
        ];

        return $this->stream('pixelfed-muted-and-blocked-accounts.json', function () use ($data) {
            echo json_encode($data, self::JSON_FLAGS);
        });
    }

    protected function stream(string $filename, callable $callback): StreamedResponse
    {
        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);
    }

    protected function fractal(): Manager
    {
        $fractal = new Manager;
        $fractal->setSerializer(new ArraySerializer);

        return $fractal;
    }
}
