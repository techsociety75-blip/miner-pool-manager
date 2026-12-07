@extends('layouts.app', ['title' => 'Two-factor code'])

@section('content')
    <h1>Two-factor authentication</h1>
    <form method="POST" action="{{ route('two-factor.challenge') }}" class="card">
        @csrf
        <label for="code">6-digit code from your authenticator app</label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" required autofocus>
        <p><button>Verify</button></p>
    </form>
@endsection
