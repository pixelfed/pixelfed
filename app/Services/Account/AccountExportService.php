<?php

namespace App\Services\Account;

use App\Models\Profile;
use App\Models\Status;
use App\Transformer\ActivityPub\ProfileTransformer;
use App\Transformer\Api\StatusTransformer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountExportService
{
    public const TYPES = ['account', 'following', 'followers', 'statuses', 'mutes-blocks'];

    protected const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    protected const CHUNK_SIZE = 500;

    public static function download(Profile $profile, string $type): StreamedResponse
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        return match ($type) {
            'account' => self::account($profile),
            'following' => self::relations($profile, 'following'),
            'followers' => self::relations($profile, 'followers'),
            'statuses' => self::statuses($profile),
            'mutes-blocks' => self::mutesAndBlocks($profile),
        };
    }

    protected static function account(Profile $profile): StreamedResponse
    {
        $data = (new ProfileTransformer)->transform($profile);

        return self::stream('pixelfed-account.json', function () use ($data) {
            echo json_encode($data, self::JSON_FLAGS);
        });
    }

    protected static function relations(Profile $profile, string $relation): StreamedResponse
    {
        return self::stream("pixelfed-{$relation}.json", function () use ($profile, $relation) {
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

    protected static function statuses(Profile $profile): StreamedResponse
    {
        return self::stream('pixelfed-statuses.json', function () use ($profile) {
            $transformer = new StatusTransformer;
            $first = true;
            echo '[';
            Status::whereProfileId($profile->id)
                ->chunkById(self::CHUNK_SIZE, function ($statuses) use ($transformer, &$first) {
                    foreach ($statuses as $status) {
                        echo ($first ? "\n" : ",\n").json_encode($transformer->transform($status), self::JSON_FLAGS);
                        $first = false;
                    }
                    flush();
                });
            echo $first ? ']' : "\n]";
        });
    }

    protected static function mutesAndBlocks(Profile $profile): StreamedResponse
    {
        $data = [
            'muted' => $profile->mutedProfileUrls()->values(),
            'blocked' => $profile->blockedProfileUrls()->values(),
        ];

        return self::stream('pixelfed-muted-and-blocked-accounts.json', function () use ($data) {
            echo json_encode($data, self::JSON_FLAGS);
        });
    }

    protected static function stream(string $filename, callable $callback): StreamedResponse
    {
        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);
    }
}
