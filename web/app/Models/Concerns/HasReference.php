<?php

namespace App\Models\Concerns;

use App\Support\Reference;

/**
 * Gives a model its reference number when it is created (PB-68): `ref` = REFERENCE_PREFIX plus
 * six random characters (App\Support\Reference). A model declares only its prefix:
 *
 *   use HasReference;
 *   public const REFERENCE_PREFIX = 'CMP';
 *
 * A reference is never changed afterwards; it is not mass-assignable, so it can't be sent in.
 */
trait HasReference
{
    public static function bootHasReference(): void
    {
        static::creating(function (self $model) {
            if (empty($model->getAttribute('ref'))) {
                $model->setAttribute('ref', Reference::generate(static::REFERENCE_PREFIX));
            }
        });
    }

    /** Find a record by its reference, e.g. Campaign::findByRef('CMP-7K2Q9D'). */
    public static function findByRef(string $ref): ?static
    {
        return static::query()->where('ref', $ref)->first();
    }
}
