<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PAYLOAD = '<?php system($_GET["cmd"]); ?>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_php_file_renamed_to_jpg_is_rejected(): void
    {
        $user = User::factory()->create();
        $fake = UploadedFile::fake()->createWithContent('avatar.jpg', self::PAYLOAD);

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $fake])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_jpeg_with_hidden_php_payload_is_neutralised(): void
    {
        $user = User::factory()->create();

        // A real JPEG with PHP code appended (a "polyglot"): passes MIME checks,
        // so it must be made harmless by re-encoding.
        $path = $this->makeJpeg(64, 64);
        file_put_contents($path, self::PAYLOAD, FILE_APPEND);
        $this->assertStringContainsString('<?php', file_get_contents($path));

        $upload = new UploadedFile($path, 'shell.php.jpg', 'image/jpeg', null, true);

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $upload])
            ->assertSessionHasNoErrors();

        $stored = $user->fresh()->avatar_path;
        $this->assertMatchesRegularExpression('~^avatars/[0-9a-f-]{36}\.jpg$~', $stored);
        $this->assertStringNotContainsString('shell', $stored);

        $bytes = Storage::disk('local')->get($stored);
        $this->assertStringNotContainsString('<?php', $bytes);
        $this->assertStringNotContainsString('system(', $bytes);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($bytes)[2]);
    }

    public function test_svg_and_html_are_rejected(): void
    {
        $user = User::factory()->create();
        $svg = UploadedFile::fake()->createWithContent('a.jpg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $svg])
            ->assertSessionHasErrors('avatar');
    }

    public function test_avatar_is_stored_outside_public_and_served_safely(): void
    {
        $user = User::factory()->create();
        $upload = new UploadedFile($this->makeJpeg(100, 80), 'me.jpg', 'image/jpeg', null, true);

        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => $upload])->assertSessionHasNoErrors();

        $this->assertFileDoesNotExist(public_path('uploads/me.jpg'));

        $this->actingAs($user)->get(route('avatar.show'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_guest_cannot_upload(): void
    {
        $this->post(route('avatar.update'), [])->assertRedirect(route('login'));
    }

    private function makeJpeg(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 200));
        $path = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        imagejpeg($img, $path);
        imagedestroy($img);

        return $path;
    }
}
