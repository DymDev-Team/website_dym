<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Photos d'une fiche (colonne JSON « gallery » : [{path, caption}]), exposées
 * avec leur URL publique dans « gallery_photos ». Le modèle doit aussi utiliser
 * HasMediaUrls, caster « gallery » en tableau et ajouter « gallery_photos ».
 */
trait HasGallery
{
    /**
     * Photos in the chosen order, with their public URL.
     *
     * @return Attribute<list<array{path: string, url: string|null, caption: string|null}>, never>
     */
    protected function galleryPhotos(): Attribute
    {
        return Attribute::get(fn () => array_map(fn (array $photo) => [
            'path' => $photo['path'],
            'url' => $this->mediaUrl($photo['path']),
            'caption' => $photo['caption'] ?? null,
        ], $this->gallery ?? []));
    }
}
