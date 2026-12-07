@extends('layouts.app', ['title' => 'Register'])

@section('content')
    <h1>Create an account</h1>
    <form method="POST" action="{{ route('register') }}" class="card">
        @csrf
        <label for="name">Name</label>
        <input id="name" name="name" value="{{ old('name') }}" required autofocus>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username">
        <label for="password">Password (min. 12 characters, letters and numbers)</label>
        <input id="password" name="password" type="password" required autocomplete="new-password">
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
        <p><button>Register</button></p>
    </form>
    <p>Already registered? <a href="{{ route('login') }}">Log in</a></p>
@endsection
