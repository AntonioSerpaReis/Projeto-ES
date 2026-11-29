<?php

namespace Tests\Feature\Utilizadores;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('media-library.disk_name'));
    }

    public function test_upload_stores_photo_and_updates_avatar_url(): void
    {
        $user = User::factory()->create(['avatar_url' => null]);

        $this->actingAs($user)
            ->from('/perfil')
            ->post('/perfil/foto', ['avatar' => UploadedFile::fake()->image('eu.png', 200, 200)->size(500)])
            ->assertRedirect('/perfil')
            ->assertSessionHas('success', 'Fotografia de perfil atualizada.');

        $user->refresh();
        $media = $user->getFirstMedia(User::AVATAR_COLLECTION);

        $this->assertNotNull($media);
        $this->assertSame($media->getUrl(), $user->avatar_url);
        Storage::disk(config('media-library.disk_name'))->assertExists($media->getPathRelativeToRoot());
    }

    public function test_new_photo_replaces_the_previous_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/perfil/foto', ['avatar' => UploadedFile::fake()->image('a.jpg')]);
        $this->actingAs($user)->post('/perfil/foto', ['avatar' => UploadedFile::fake()->image('b.jpg')]);

        $this->assertCount(1, $user->fresh()->getMedia(User::AVATAR_COLLECTION));
    }

    public function test_rejects_large_files_and_other_formats(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/perfil/foto', ['avatar' => UploadedFile::fake()->image('grande.png')->size(3000)])
            ->assertSessionHasErrors(['avatar' => 'A fotografia não pode ter mais de 2 MB.']);

        $this->actingAs($user)
            ->post('/perfil/foto', ['avatar' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors(['avatar' => 'A fotografia tem de ser PNG ou JPG.']);

        $this->assertNull($user->fresh()->getFirstMedia(User::AVATAR_COLLECTION));
    }

    public function test_guest_cannot_upload(): void
    {
        $this->post('/perfil/foto', ['avatar' => UploadedFile::fake()->image('a.png')])
            ->assertRedirect(route('login'));
    }
}
