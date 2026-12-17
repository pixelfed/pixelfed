<?php

use App\Services\FollowerService;

it('treats an int and a numeric string id as the same profile', function () {
    expect(FollowerService::follows(5, '5'))->toBeFalse()
        ->and(FollowerService::follows('5', 5))->toBeFalse()
        ->and(FollowerService::follows(5, 5))->toBeFalse()
        ->and(FollowerService::follows('5', '5'))->toBeFalse();
});

it('returns false when either id is missing', function () {
    expect(FollowerService::follows(null, 5))->toBeFalse()
        ->and(FollowerService::follows(5, null))->toBeFalse()
        ->and(FollowerService::follows(null, null))->toBeFalse();
});
