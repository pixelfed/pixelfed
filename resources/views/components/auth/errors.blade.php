@props(['except' => []])

@php
    $messages = collect($errors->getMessages())->except($except)->flatten()->unique()->values();
@endphp

@if ($messages->isNotEmpty())
    <x-auth.alert tone="error">
        @foreach ($messages as $message)
            <p @class(['mt-1' => ! $loop->first])>{{ $message }}</p>
        @endforeach
    </x-auth.alert>
@endif
