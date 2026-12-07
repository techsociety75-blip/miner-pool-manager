<?php

namespace App\Http\Controllers;

use App\Support\ImageSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * How a "shell.php renamed to avatar.jpg" can never run:
 *
 * 1. Validation checks the REAL content type (finfo / magic bytes), not the
 *    extension: a PHP text file is "text/x-php" and is rejected.
 * 2. The image is decoded with GD and RE-ENCODED to a fresh JPEG. Only pixels
 *    survive; anything appended or hidden in metadata (polyglot files,
 *    EXIF payloads) is dropped. If GD cannot decode it, it is rejected.
 * 3. The new file gets a random name + a ".jpg" extension WE choose. The
 *    client's file name is never used.
 * 4. It is stored on the PRIVATE disk (storage/app/private), outside the web
 *    root, so the web server can never execute it, even if it were PHP.
 * 5. It is served through this controller with a fixed image/jpeg type and
 *    "X-Content-Type-Options: nosniff".
 * (Defence in depth for deploys: Nginx also denies PHP execution in any
 *  upload folder – see README.)
 */
class AvatarController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'avatar' => [
                'required',
                'file',
                'max:2048', // KB
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000',
            ],
        ]);

        $jpeg = ImageSanitizer::toJpeg($request->file('avatar')->getRealPath());

        if ($jpeg === null) {
            throw ValidationException::withMessages(['avatar' => 'The file is not a valid image.']);
        }

        $user = $request->user();
        $path = 'avatars/'.Str::uuid().'.jpg';

        Storage::disk('local')->put($path, $jpeg);

        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => $path])->save();

        return back()->with('status', 'Profile picture updated.');
    }

    public function show(Request $request): StreamedResponse
    {
        $path = $request->user()->avatar_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'avatar.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="avatar.jpg"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
