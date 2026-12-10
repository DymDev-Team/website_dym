<?php

use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Les migrations importent le contenu initial du site : on repart de zéro.
    Post::query()->delete();

    Storage::fake('public');
    $this->admin = User::factory()->admin()->create();
});

test('a post gets a unique slug from its title', function () {
    Post::factory()->create(['title' => 'Nouveau chantier', 'slug' => 'nouveau-chantier']);

    $this->actingAs($this->admin)
        ->post(route('admin.posts.store'), [
            'title' => 'Nouveau chantier',
            'category' => 'Chantier',
            'image' => UploadedFile::fake()->image('chantier.jpg'),
            'published_at' => now()->toDateTimeString(),
        ])
        ->assertRedirect(route('admin.posts.index'));

    expect(Post::query()->latest('id')->first()->slug)->toBe('nouveau-chantier-2');
});

test('a post without publication date is a draft', function () {
    $this->actingAs($this->admin)->post(route('admin.posts.store'), [
        'title' => 'Brouillon',
        'category' => 'Entreprise',
        'image' => UploadedFile::fake()->image('draft.jpg'),
    ]);

    $post = Post::query()->sole();

    expect($post->published_at)->toBeNull()
        ->and($post->isPublished())->toBeFalse();
});

test('a post slug can be changed', function () {
    $post = Post::factory()->create(['title' => 'Titre', 'slug' => 'titre']);

    $this->actingAs($this->admin)
        ->put(route('admin.posts.update', $post), [
            'title' => 'Titre',
            'slug' => 'Nouvelle Adresse',
            'category' => 'Réalisation',
        ])
        ->assertRedirect(route('admin.posts.index'));

    expect($post->refresh()->slug)->toBe('nouvelle-adresse');
});

test('posts can be searched by title', function () {
    Post::factory()->create(['title' => 'Portail en fer forgé']);
    Post::factory()->create(['title' => 'Salon agricole']);

    $this->actingAs($this->admin)
        ->get(route('admin.posts.index', ['search' => 'portail']))
        ->assertInertia(fn ($page) => $page->has('posts.data', 1)->where('posts.data.0.title', 'Portail en fer forgé'));
});

test('a post keeps its photos in the chosen order, with their captions', function () {
    Storage::disk('public')->put('media/atelier.jpg', 'jpg');
    Storage::disk('public')->put('media/pose.jpg', 'jpg');
    $post = Post::factory()->create(['title' => 'Claustra', 'slug' => 'claustra']);

    $this->actingAs($this->admin)
        ->put(route('admin.posts.update', $post), [
            'title' => 'Claustra',
            'category' => 'Conseils',
            'gallery' => [
                ['path' => 'media/pose.jpg', 'caption' => 'Pose à Cocody'],
                ['path' => 'media/atelier.jpg', 'caption' => ''],
            ],
        ])
        ->assertRedirect(route('admin.posts.index'));

    expect($post->refresh()->gallery)->toBe([
        ['path' => 'media/pose.jpg', 'caption' => 'Pose à Cocody'],
        ['path' => 'media/atelier.jpg', 'caption' => null],
    ])
        ->and($post->gallery_photos[0]['url'])->toBe(Storage::disk('public')->url('media/pose.jpg'));

    // Une photo utilisée dans la galerie ne peut pas être supprimée de la médiathèque.
    $this->actingAs($this->admin)
        ->delete(route('admin.media.destroy'), ['path' => 'media/pose.jpg'])
        ->assertSessionHasErrors('path');

    // Sans photo envoyée, la galerie est vidée ; les fichiers restent dans la médiathèque.
    $this->actingAs($this->admin)
        ->put(route('admin.posts.update', $post), ['title' => 'Claustra', 'category' => 'Conseils'])
        ->assertRedirect(route('admin.posts.index'));

    expect($post->refresh()->gallery)->toBeNull()
        ->and(Storage::disk('public')->exists('media/pose.jpg'))->toBeTrue();
});

test('a post photo must come from the media library', function () {
    $post = Post::factory()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.posts.update', $post), [
            'title' => $post->title,
            'category' => $post->category,
            'gallery' => [['path' => '../../.env']],
        ])
        ->assertSessionHasErrors('gallery.0.path');
});

test('photos uploaded from the post form come back in JSON, ready to use', function () {
    $this->actingAs($this->admin)
        ->postJson(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('chantier.jpg')]])
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonStructure(['items' => [['path', 'url']]]);
});

test('the public page of a post sends its photos', function () {
    Storage::disk('public')->put('media/pose.jpg', 'jpg');
    $post = Post::factory()->create([
        'slug' => 'claustra',
        'gallery' => [['path' => 'media/pose.jpg', 'caption' => 'Pose à Cocody']],
    ]);

    $this->get(route('posts.show', $post))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('post')
            ->where('post.gallery_photos.0.caption', 'Pose à Cocody')
            ->where('post.gallery_photos.0.url', Storage::disk('public')->url('media/pose.jpg'))
            ->missing('post.gallery'));
});
