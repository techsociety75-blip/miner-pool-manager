@extends('layouts.app', ['title' => $miner->name])

@section('content')
    <h1>{{ $miner->name }}</h1>
    <p>IP <code>{{ $miner->ip_address }}</code> · worker <code>{{ $miner->worker_name }}</code></p>

    <form method="POST" action="{{ route('miners.pool.update', $miner) }}" class="card">
        @csrf
        @method('PATCH')
        <label for="pool_url">Pool URL</label>
        <input id="pool_url" name="pool_url" value="{{ old('pool_url', $miner->pool_url) }}" required>
        <p><button>Save pool</button></p>
    </form>

    <h2>Pool change history</h2>
    <table>
        <thead><tr><th>When (UTC)</th><th>By</th><th>Old</th><th>New</th><th>IP</th></tr></thead>
        <tbody>
        @forelse ($changes as $change)
            <tr>
                <td>{{ $change->created_at }}</td>
                <td>{{ $change->user?->name ?? 'deleted user' }}</td>
                <td><code>{{ $change->old_pool_url ?? '—' }}</code></td>
                <td><code>{{ $change->new_pool_url }}</code></td>
                <td>{{ $change->ip_address }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No changes yet.</td></tr>
        @endforelse
        </tbody>
    </table>
@endsection
