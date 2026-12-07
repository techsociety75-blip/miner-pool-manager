# Part 2 – Code review

## Original code

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}

public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

## Problems in `updatePool`

| # | Problem | Why it matters |
|---|---------|----------------|
| 1 | **No authorization (IDOR).** Any logged-in user can change *any* miner by changing `$minerId`. | An attacker can point everyone's miners to his own pool and take their hashrate. The most serious bug here. |
| 2 | **`find()` without a null check.** A wrong id gives `null`, then `$miner->pool_url` throws → 500 error. | Crash, and different responses for existing / missing ids let an attacker enumerate miners. Use route-model binding or `findOrFail()`. |
| 3 | **No validation.** `pool_url` can be empty, `http://…`, `javascript:…`, 10 KB long, contain credentials, etc. | Bad data is pushed to miner firmware; stored XSS if it is ever printed without escaping. |
| 4 | **`worker` is changed too, with no validation** – and the column is called `worker_name` in this app. | The endpoint does more than its name says; unvalidated input written to the DB. |
| 5 | **No audit log.** | Nobody can see who redirected a miner, when, and from which IP. The task requires it. |
| 6 | **No rate limit.** | Can be scripted to flip pools or brute-force ids. |
| 7 | **No transaction / lock** (once auditing is added). | Two parallel requests can write a wrong "old value" in the log. |
| 8 | **Middleware not visible** – must be behind `auth` (and the route should be `PATCH`, with CSRF). | Otherwise unauthenticated or cross-site requests could change pools. |
| 9 | `return back()` with no feedback; untyped `$minerId`. | Minor: UX and readability. |

## Problems in `avatar`

| # | Problem | Why it matters |
|---|---------|----------------|
| 1 | **Saved inside `public/` with the client's file name.** Upload `shell.php` → `https://site/uploads/shell.php` runs on the server. | **Remote code execution** – full server takeover. |
| 2 | **No validation at all** – no type, size or "is it really an image" check. | Any file, any size (disk filling, DoS). |
| 3 | **Client file name is trusted.** | Path tricks, overwriting another user's file (`avatar.jpg`), names like `x.php.jpg` or `.htaccess`. |
| 4 | **Extension / MIME from the client are trusted** (renamed PHP or polyglot JPEG+PHP). | Bypasses naive checks. |
| 5 | **Not linked to the user** – the user record is never updated, and the old file is never deleted. | Feature doesn't work; orphaned files pile up. |
| 6 | **Null file** (`file()` returns null) → 500 error. | Crash. |
| 7 | **No rate limit.** | Disk-filling abuse. |

## Fixed version

```php
// routes/web.php
Route::middleware('auth')->group(function () {
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates');            // 10/min per user
    Route::post('/profile/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:uploads');
});
```

```php
public function updatePool(Request $request, Miner $miner): RedirectResponse
{
    Gate::authorize('updatePool', $miner);                // 403 unless $miner->user_id === auth id

    $data = $request->validate([
        'pool_url' => ['required', new StratumUrl],        // stratum+tcp|ssl://host:port only
    ]);

    DB::transaction(function () use ($request, $miner, $data) {
        $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
        $old = $locked->pool_url;

        if ($old === $data['pool_url']) {
            return;
        }

        $locked->update(['pool_url' => $data['pool_url']]);

        PoolChangeLog::create([
            'miner_id'     => $locked->id,
            'user_id'      => $request->user()->id,
            'old_pool_url' => $old,
            'new_pool_url' => $data['pool_url'],
            'ip_address'   => $request->ip(),
            'user_agent'   => substr((string) $request->userAgent(), 0, 255),
        ]);
    });

    return redirect()->route('miners.show', $miner)->with('status', 'Pool URL updated.');
}
```
(Changing the worker name, if needed, belongs in its own validated endpoint.)

```php
public function update(Request $request): RedirectResponse
{
    $request->validate([
        'avatar' => ['required', 'file', 'max:2048',
                     'mimes:jpg,jpeg,png,webp',                    // checks real content, not the name
                     'mimetypes:image/jpeg,image/png,image/webp',
                     'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000'],
    ]);

    // Decode + re-encode with GD: only pixels survive, hidden PHP/EXIF payloads are dropped.
    $jpeg = ImageSanitizer::toJpeg($request->file('avatar')->getRealPath());
    if ($jpeg === null) {
        throw ValidationException::withMessages(['avatar' => 'The file is not a valid image.']);
    }

    $user = $request->user();
    $path = 'avatars/'.Str::uuid().'.jpg';                 // our name, our extension
    Storage::disk('local')->put($path, $jpeg);             // storage/app/private – outside the web root

    if ($user->avatar_path) {
        Storage::disk('local')->delete($user->avatar_path);
    }
    $user->forceFill(['avatar_path' => $path])->save();

    return back()->with('status', 'Profile picture updated.');
}
// Served by a controller with Content-Type: image/jpeg and X-Content-Type-Options: nosniff.
```

The full working version is in `app/Http/Controllers/MinerController.php`, `AvatarController.php`
and `app/Support/ImageSanitizer.php`, and it is covered by `tests/Feature/*`.
