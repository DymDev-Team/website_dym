<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('each published project has its own page', function () {
    $project = Project::factory()->create(['description' => "Une fabrication sur mesure.\nUne finition soignee."]);

    $this->get(route('realisations.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('realisation')
            ->where('project.id', $project->id)
            ->where('project.description', $project->description)
            ->where('project.image_url', $project->image_url));
});

test('unpublished and missing projects cannot be viewed', function () {
    $project = Project::factory()->create(['is_published' => false]);

    $this->get(route('realisations.show', $project))->assertNotFound();
    $this->get(route('realisations.show', 999999))->assertNotFound();
});

test('editing a project in the panel updates only its public page', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();
    $other = Project::factory()->create(['description' => 'Autre projet']);

    $this->actingAs($admin)->put(route('admin.projects.update', $project), [
        'title' => 'Pergola personnalisee',
        'category' => $project->category,
        'description' => 'Description publique modifiee depuis le panel.',
        'is_published' => true,
    ])->assertSessionHasNoErrors()->assertRedirect(route('admin.projects.index'));

    $this->get(route('realisations.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.title', 'Pergola personnalisee')
            ->where('project.description', 'Description publique modifiee depuis le panel.'));

    expect($other->refresh()->description)->toBe('Autre projet');
});

test('a project keeps its other photos in the chosen order, with their captions', function () {
    Storage::fake('public');
    Storage::disk('public')->put('media/atelier.jpg', 'jpg');
    Storage::disk('public')->put('media/pose.jpg', 'jpg');
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create(['title' => 'Pergola']);

    $this->actingAs($admin)
        ->put(route('admin.projects.update', $project), [
            'title' => 'Pergola',
            'category' => $project->category,
            'is_published' => true,
            'gallery' => [
                ['path' => 'media/pose.jpg', 'caption' => 'Pose sur site'],
                ['path' => 'media/atelier.jpg', 'caption' => ''],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.projects.index'));

    expect($project->refresh()->gallery)->toBe([
        ['path' => 'media/pose.jpg', 'caption' => 'Pose sur site'],
        ['path' => 'media/atelier.jpg', 'caption' => null],
    ])
        ->and($project->gallery_photos[0]['url'])->toBe(Storage::disk('public')->url('media/pose.jpg'));

    // Une photo utilisée dans la galerie ne peut pas être supprimée de la médiathèque.
    $this->actingAs($admin)
        ->delete(route('admin.media.destroy'), ['path' => 'media/pose.jpg'])
        ->assertSessionHasErrors('path');

    // Sans photo envoyée, la galerie est vidée ; les fichiers restent dans la médiathèque.
    $this->actingAs($admin)
        ->put(route('admin.projects.update', $project), [
            'title' => 'Pergola',
            'category' => $project->category,
            'is_published' => true,
        ])
        ->assertRedirect(route('admin.projects.index'));

    expect($project->refresh()->gallery)->toBeNull()
        ->and(Storage::disk('public')->exists('media/pose.jpg'))->toBeTrue();
});

test('a project photo must come from the media library', function () {
    $admin = User::factory()->admin()->create();
    $project = Project::factory()->create();

    $this->actingAs($admin)
        ->put(route('admin.projects.update', $project), [
            'title' => $project->title,
            'category' => $project->category,
            'gallery' => [['path' => '../../.env']],
        ])
        ->assertSessionHasErrors('gallery.0.path');
});

test('the public page of a project sends its other photos', function () {
    Storage::fake('public');
    Storage::disk('public')->put('media/pose.jpg', 'jpg');
    $project = Project::factory()->create([
        'gallery' => [['path' => 'media/pose.jpg', 'caption' => 'Pose sur site']],
    ]);

    $this->get(route('realisations.show', $project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('realisation')
            ->where('project.gallery_photos.0.caption', 'Pose sur site')
            ->where('project.gallery_photos.0.url', Storage::disk('public')->url('media/pose.jpg'))
            ->missing('project.gallery'));
});
