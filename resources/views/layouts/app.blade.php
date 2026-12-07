<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Miners' }} · {{ config('app.name') }}</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 860px; margin: 2rem auto; padding: 0 1rem; color: #1f2933; }
        nav { display: flex; gap: 1rem; align-items: center; margin-bottom: 1.5rem; border-bottom: 1px solid #e4e7eb; padding-bottom: .75rem; }
        nav .spacer { flex: 1; }
        input, button { font: inherit; padding: .45rem .6rem; }
        input { border: 1px solid #cbd2d9; border-radius: 4px; width: 100%; box-sizing: border-box; }
        button { background: #1f6feb; color: #fff; border: 0; border-radius: 4px; cursor: pointer; }
        button.link { background: none; color: #1f6feb; padding: 0; }
        label { display: block; margin: .6rem 0 .2rem; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
        th, td { text-align: left; padding: .4rem; border-bottom: 1px solid #e4e7eb; font-size: .95rem; }
        .card { border: 1px solid #e4e7eb; border-radius: 6px; padding: 1rem; margin: 1rem 0; }
        .status { background: #e3f9e5; padding: .6rem; border-radius: 4px; }
        .errors { background: #ffe3e3; padding: .6rem; border-radius: 4px; }
        code { background: #f5f7fa; padding: .1rem .3rem; }
        img.avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
    </style>
</head>
<body>
@auth
    <nav>
        @if (auth()->user()->avatar_path)
            <img class="avatar" src="{{ route('avatar.show') }}" alt="">
        @endif
        <strong>{{ auth()->user()->name }}</strong>
        <a href="{{ route('miners.index') }}">Miners</a>
        <a href="{{ route('two-factor.show') }}">Security</a>
        <span class="spacer"></span>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="link">Log out</button></form>
    </nav>
@endauth

@if (session('status'))
    <p class="status">{{ session('status') }}</p>
@endif

@if ($errors->any())
    <div class="errors">
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

@yield('content')
</body>
</html>
