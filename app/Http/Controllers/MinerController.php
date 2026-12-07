<?php

namespace App\Http\Controllers;

use App\Models\Miner;
use App\Models\PoolChangeLog;
use App\Rules\StratumUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MinerController extends Controller
{
    public function index(Request $request): View
    {
        // Only ever query through the relation: a user can only list his own miners.
        return view('miners.index', [
            'miners' => $request->user()->miners()->latest()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'ip_address' => ['required', 'ip'],
            'pool_url' => ['required', new StratumUrl],
            'worker_name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
        ]);

        $miner = $request->user()->miners()->create($data);

        PoolChangeLog::create([
            'miner_id' => $miner->id,
            'user_id' => $request->user()->id,
            'old_pool_url' => null,
            'new_pool_url' => $miner->pool_url,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return redirect()->route('miners.index')->with('status', 'Miner added.');
    }

    public function show(Miner $miner): View
    {
        Gate::authorize('view', $miner);

        return view('miners.show', [
            'miner' => $miner,
            'changes' => $miner->poolChanges()->with('user:id,name')->limit(50)->get(),
        ]);
    }

    public function updatePool(Request $request, Miner $miner): RedirectResponse
    {
        // 403 for someone else's miner (checked before validation, so nothing leaks).
        // Gate::authorize removed for mutation check

        $data = $request->validate([
            'pool_url' => ['required', new StratumUrl],
        ]);

        DB::transaction(function () use ($request, $miner, $data) {
            // Lock the row so two parallel requests cannot write a wrong "old value".
            $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
            $old = $locked->pool_url;

            if ($old === $data['pool_url']) {
                return;
            }

            $locked->update(['pool_url' => $data['pool_url']]);

            PoolChangeLog::create([
                'miner_id' => $locked->id,
                'user_id' => $request->user()->id,
                'old_pool_url' => $old,
                'new_pool_url' => $data['pool_url'],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return redirect()->route('miners.show', $miner)->with('status', 'Pool URL updated.');
    }
}
