@extends('layouts.app', ['title' => 'My miners'])

@section('content')
    <h1>My miners</h1>

    <table>
        <thead><tr><th>Name</th><th>IP address</th><th>Pool URL</th><th>Worker</th><th></th></tr></thead>
        <tbody>
        @forelse ($miners as $miner)
            <tr>
                <td>{{ $miner->name }}</td>
                <td><code>{{ $miner->ip_address }}</code></td>
                <td><code>{{ $miner->pool_url }}</code></td>
                <td>{{ $miner->worker_name }}</td>
                <td><a href="{{ route('miners.show', $miner) }}">Change pool</a></td>
            </tr>
        @empty
            <tr><td colspan="5">No miners yet.</td></tr>
        @endforelse
        </tbody>
    </table>

    <form method="POST" action="{{ route('miners.store') }}" class="card">
        @csrf
        <h2>Add a miner</h2>
        <label for="name">Name</label>
        <input id="name" name="name" value="{{ old('name') }}" required maxlength="100">
        <label for="ip_address">IP address</label>
        <input id="ip_address" name="ip_address" value="{{ old('ip_address') }}" required placeholder="192.168.1.50">
        <label for="pool_url">Pool URL</label>
        <input id="pool_url" name="pool_url" value="{{ old('pool_url') }}" required placeholder="stratum+tcp://pool.example.com:3333">
        <label for="worker_name">Worker name</label>
        <input id="worker_name" name="worker_name" value="{{ old('worker_name') }}" required maxlength="100" placeholder="rig01">
        <p><button>Add miner</button></p>
    </form>

    <form method="POST" action="{{ route('avatar.update') }}" enctype="multipart/form-data" class="card">
        @csrf
        <h2>Profile picture</h2>
        <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
        <p><button>Upload</button></p>
    </form>
@endsection
