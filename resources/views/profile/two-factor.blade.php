@extends('layouts.app', ['title' => 'Security'])

@section('content')
    <h1>Two-factor authentication</h1>

    @if ($user->hasTwoFactorEnabled())
        <p class="status">2FA is <strong>on</strong> since {{ $user->two_factor_confirmed_at }}.</p>
        <form method="POST" action="{{ route('two-factor.disable') }}" class="card">
            @csrf
            @method('DELETE')
            <label for="password">Confirm your password to turn 2FA off</label>
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <p><button>Turn off 2FA</button></p>
        </form>
    @elseif ($secret)
        <div class="card">
            <p>1. Add this key to Google Authenticator / Authy / 1Password (choose "enter a setup key"):</p>
            <p><code style="font-size:1.1rem;letter-spacing:.1em">{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
            <p style="word-break:break-all">or open: <code>{{ $uri }}</code></p>
            <form method="POST" action="{{ route('two-factor.confirm') }}">
                @csrf
                <label for="code">2. Enter the 6-digit code it shows</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required>
                <p><button>Confirm and turn on</button></p>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('two-factor.enable') }}" class="card">
            @csrf
            <label for="password">Confirm your password to set up 2FA</label>
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <p><button>Set up 2FA</button></p>
        </form>
    @endif
@endsection
