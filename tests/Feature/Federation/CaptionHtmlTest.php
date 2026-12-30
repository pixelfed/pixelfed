<?php

use App\Models\Status;
use App\Models\User;
use App\Transformer\ActivityPub\Verb\CreateNote;
use App\Transformer\ActivityPub\Verb\Note;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(LazilyRefreshDatabase::class);

it('renders captions as paragraphs', function (?string $caption, string $expected) {
    $status = new Status;
    $status->caption = $caption;

    expect($status->captionToHtml())->toBe($expected);
})->with([
    'no caption' => [null, ''],
    'only whitespace' => [" \n ", ''],
    'single line' => ['One', '<p>One</p>'],
    'line break' => ["One\nTwo", '<p>One<br />Two</p>'],
    'blank line' => ["One\n\nTwo", '<p>One</p><p>Two</p>'],
    'several blank lines with spaces' => ["One\n \n\n  \nTwo", '<p>One</p><p>Two</p>'],
    'windows newlines' => ["One\r\nTwo\r\n\r\nThree", '<p>One<br />Two</p><p>Three</p>'],
    'surrounding newlines' => ["\n\nOne\n\n", '<p>One</p>'],
    'multibyte text' => ["Åsa à\n\n日本語", '<p>Åsa à</p><p>日本語</p>'],
]);

it('federates trailing hashtags as their own paragraph', function () {
    Queue::fake();

    $user = User::factory()->create()->refresh();
    $status = Status::factory()->create([
        'profile_id' => $user->profile_id,
        'caption' => "Sunset\n\n#beach #sea",
    ])->fresh();

    $content = (new Note)->transform($status)['content'];

    expect($content)->toMatch('~^<p>Sunset</p><p><a [^>]+>#beach</a> <a [^>]+>#sea</a></p>$~')
        ->and((new CreateNote)->transform($status)['object']['content'])->toBe($content);
});
