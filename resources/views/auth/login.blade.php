@extends('layouts.app', ['title' => 'Log in'])

@section('content')
    <h1>Log in</h1>
    <form method="POST" action="{{ route('login') }}" class="card">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <label><input type="checkbox" name="remember" style="width:auto"> Remember me</label>
        <p><button>Log in</button></p>
    </form>
    <p>No account? <a href="{{ route('register') }}">Register</a></p>
@endsection
