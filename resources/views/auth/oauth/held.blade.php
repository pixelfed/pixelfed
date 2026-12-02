<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config_cache('app.name') }} - {{ $held === 'review' ? 'Waiting for approval' : 'App turned off' }}</title>
    <link href="{{ mix('/css/app.css') }}" rel="stylesheet">
    <style>
        .passport-held {
            background-color: #f5f6f8;
            min-height: 100vh;
        }

        .passport-held .held-wrap {
            max-width: 460px;
            margin: 0 auto;
            padding: 64px 16px 32px;
        }

        .passport-held .held-card {
            border-radius: 14px;
        }

        .passport-held .held-card .card-body {
            padding: 2rem;
        }

        .passport-held .held-tile {
            width: 64px;
            height: 64px;
            margin: 0 auto 1.25rem;
            border-radius: 16px;
            background: #e8e8ed;
            color: #111113;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 800;
        }
    </style>
</head>

<body class="passport-held">
    <main class="held-wrap">
        <div class="card held-card shadow-sm border-0">
            <div class="card-body text-center">
                <div class="held-tile" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</div>
                @if($held === 'review')
                <h1 class="h4 font-weight-bold mb-2">{{ $name }} is waiting for approval</h1>
                <p class="text-muted mb-4">The admins of {{ config('pixelfed.domain.app') }} check new apps before they can sign anyone in. Try again later.</p>
                @else
                <h1 class="h4 font-weight-bold mb-2">{{ $name }} can't sign in here</h1>
                <p class="text-muted mb-4">The admins of {{ config('pixelfed.domain.app') }} have turned this app off.</p>
                @endif
                <a href="/" class="btn btn-primary btn-block rounded-pill font-weight-bold">Go to {{ config_cache('app.name') }}</a>
            </div>
        </div>
    </main>
</body>

</html>
